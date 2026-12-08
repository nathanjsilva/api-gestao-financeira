<?php

namespace App\Services;

use App\Exceptions\RecursoNaoEncontradoException;
use App\Models\ReserveAccount;
use App\Models\ReserveAccountEntry;
use App\Models\ReserveAccountStatusEntry;
use App\Repositories\ReserveAccountEntryRepository;
use App\Repositories\ReserveAccountRepository;
use App\Repositories\ReserveAccountStatusRepository;
use App\Support\Competencia;
use DomainException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Itens patrimoniais (Reserva ou Investimento) e seus saldos por competencia.
 *
 * Regra unica de saldo vigente: em uma competencia, vale o saldo declarado mais
 * recente ate ela. Regra unica de status: vale o ultimo status registrado ate a
 * competencia; sem registro, o item esta ativo, exceto itens legados cujo
 * arquivamento ainda precisa de revisao.
 */
class ReserveAccountService
{
    public function __construct(
        protected ReserveAccountRepository $reserveAccountRepository,
        protected ReserveAccountEntryRepository $reserveAccountEntryRepository,
        protected ReserveAccountStatusRepository $reserveAccountStatusRepository,
    ) {}

    public function listar(int $usuarioId, bool $incluirArquivadas = false): Collection
    {
        return $this->reserveAccountRepository->listarPorUsuarioId($usuarioId, $incluirArquivadas);
    }

    /**
     * Lista os itens com o saldo vigente na competencia e a diferenca em
     * relacao ao mes anterior.
     */
    public function listarComSaldo(int $usuarioId, string $competencia, bool $incluirArquivadas = false): Collection
    {
        $competenciaAnterior = (string) Competencia::de($competencia)->anterior();
        $contas = $this->reserveAccountRepository->listarComHistoricoAte($usuarioId, $competencia);

        foreach ($contas as $conta) {
            $status = $this->statusVigente($conta, $competencia);
            $vigente = $this->saldoVigente($conta, $competencia);
            $vigenteAnterior = $this->saldoVigente($conta, $competenciaAnterior);
            $saldoAtual = $vigente !== null ? (float) $vigente->balance : null;
            $saldoAnterior = $vigenteAnterior !== null ? (float) $vigenteAnterior->balance : null;

            $conta->setAttribute('active_at_competency', $this->estaAtiva($conta, $status));
            $conta->setAttribute('archive_status_needs_review', $this->arquivamentoPendente($conta, $status));
            $conta->setAttribute('effective_status_competency', $status?->competency);
            $conta->setAttribute('saldo_info', [
                'current_balance' => $saldoAtual,
                'previous_balance' => $saldoAnterior,
                'delta' => ($saldoAtual !== null && $saldoAnterior !== null)
                    ? round($saldoAtual - $saldoAnterior, 2)
                    : null,
                'is_inherited' => $vigente !== null && $vigente->competency !== $competencia,
                'note' => $vigente?->note,
            ]);
        }

        return $contas
            ->filter(fn (ReserveAccount $conta): bool => $incluirArquivadas || $conta->active_at_competency)
            ->values();
    }

    /**
     * Soma, por competencia, os saldos vigentes dos itens ativos.
     *
     * @param  list<string>  $competencias
     * @return array<string, array{reserve: float, investment: float, has_unresolved_archived_items: bool}>
     */
    public function obterTotaisPorCompetencia(int $usuarioId, array $competencias): array
    {
        $totais = array_fill_keys($competencias, [
            'reserve' => 0.0,
            'investment' => 0.0,
            'has_unresolved_archived_items' => false,
        ]);

        if (empty($competencias)) {
            return $totais;
        }

        $contas = $this->reserveAccountRepository->listarComHistoricoAte($usuarioId, max($competencias));

        foreach ($competencias as $competencia) {
            foreach ($contas as $conta) {
                $status = $this->statusVigente($conta, $competencia);
                $vigente = $this->saldoVigente($conta, $competencia);

                if ($vigente === null) {
                    continue;
                }

                if ($this->arquivamentoPendente($conta, $status)) {
                    $totais[$competencia]['has_unresolved_archived_items'] = true;

                    continue;
                }

                if ($this->estaAtiva($conta, $status)) {
                    $tipo = $conta->type === 'investment' ? 'investment' : 'reserve';
                    $totais[$competencia][$tipo] += (float) $vigente->balance;
                }
            }

            $totais[$competencia]['reserve'] = round($totais[$competencia]['reserve'], 2);
            $totais[$competencia]['investment'] = round($totais[$competencia]['investment'], 2);
        }

        return $totais;
    }

    public function criar(int $usuarioId, array $dados): ReserveAccount
    {
        return $this->reserveAccountRepository->criar($usuarioId, [
            'name' => $dados['name'],
            'type' => $dados['type'] ?? 'reserve',
        ]);
    }

    public function atualizar(int $id, int $usuarioId, array $dados): ReserveAccount
    {
        $conta = $this->obter($id, $usuarioId);
        $novoStatus = $dados['active'] ?? null;
        $competenciaStatus = $dados['competency'] ?? null;

        if ($novoStatus === true && $conta->archive_status_needs_review) {
            throw new DomainException('Confirme primeiro a competência efetiva do arquivamento.');
        }

        unset($dados['competency']);

        DB::transaction(function () use ($conta, $novoStatus, $competenciaStatus, $dados): void {
            if ($novoStatus !== null) {
                $this->reserveAccountStatusRepository->definirStatus($conta->id, $competenciaStatus, $novoStatus);
                $dados['archive_status_needs_review'] = false;
            }

            $this->reserveAccountRepository->atualizar($conta, $dados);
        });

        return $conta->refresh();
    }

    /**
     * @param  array{competency: string, entries: list<array{account_id: int, balance: numeric, note?: string|null}>}  $dados
     */
    public function definirSaldosDoMesEmLote(int $usuarioId, array $dados): Collection
    {
        return DB::transaction(function () use ($usuarioId, $dados): Collection {
            $resultado = new Collection;

            foreach ($dados['entries'] as $dadosEntrada) {
                $conta = $this->obter((int) $dadosEntrada['account_id'], $usuarioId);

                $resultado->push($this->reserveAccountEntryRepository->upsert(
                    $conta->id,
                    $dados['competency'],
                    [
                        'balance' => $dadosEntrada['balance'],
                        'note' => $dadosEntrada['note'] ?? null,
                    ],
                ));
            }

            return $resultado;
        });
    }

    public function excluirSaldosDaCompetencia(int $usuarioId, string $competencia): void
    {
        $this->reserveAccountEntryRepository->excluirPorUsuarioIdECompetencia($usuarioId, $competencia);
    }

    protected function obter(int $id, int $usuarioId): ReserveAccount
    {
        $conta = $this->reserveAccountRepository->buscarPorIdEUsuarioId($id, $usuarioId);

        if ($conta === null) {
            throw new RecursoNaoEncontradoException('Conta de reserva nao encontrada para este usuario.');
        }

        return $conta;
    }

    protected function saldoVigente(ReserveAccount $conta, string $competencia): ?ReserveAccountEntry
    {
        return $conta->entries
            ->filter(fn (ReserveAccountEntry $entrada): bool => $entrada->competency <= $competencia)
            ->last();
    }

    protected function statusVigente(ReserveAccount $conta, string $competencia): ?ReserveAccountStatusEntry
    {
        return $conta->statusEntries
            ->filter(fn (ReserveAccountStatusEntry $status): bool => $status->competency <= $competencia)
            ->last();
    }

    protected function estaAtiva(ReserveAccount $conta, ?ReserveAccountStatusEntry $status): bool
    {
        return $status?->active ?? ! $conta->archive_status_needs_review;
    }

    protected function arquivamentoPendente(ReserveAccount $conta, ?ReserveAccountStatusEntry $status): bool
    {
        return $status === null && $conta->archive_status_needs_review;
    }
}
