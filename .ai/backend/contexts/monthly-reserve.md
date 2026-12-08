# Contexto: reservas e investimentos

## Responsabilidade

O módulo registra o patrimônio do usuário por competência. O usuário cadastra **itens** classificados como Reserva (`reserve`) ou Investimento (`investment`) e declara o **saldo total** de cada item no mês. Saldos são fotografias, não aportes nem movimentos de caixa.

Arquivos centrais: ReserveAccountController, ReserveAccountEntryController, MonthlyReserveController, ReserveAccountService, MonthlyReserveService, MonthlySummaryService, ReserveAccountRepository, ReserveAccountEntryRepository, ReserveAccountStatusRepository, MonthlyReserveRepository e os models ReserveAccount, ReserveAccountEntry, ReserveAccountStatusEntry e MonthlyReserve.

## Modelos

| Model | Campos e invariantes |
|---|---|
| ReserveAccount | user_id, name, type (reserve ou investment, imutável após o cadastro), active e archive_status_needs_review. Não é excluído; é arquivado. |
| ReserveAccountEntry | reserve_account_id, competency, balance e note. Um saldo por item e competência; balance é o saldo total do item. |
| ReserveAccountStatusEntry | reserve_account_id, competency e active. Registra a partir de qual competência o item foi arquivado ou reativado. |
| MonthlyReserve | user_id, competency e observations. Um registro por usuário e competência; representa a competência registrada na tela e guarda suas observações. |

A coluna legada `monthly_reserves.investimento` e a tabela `monthly_reserve_entries` continuam no banco apenas para o arquivo e o rollback da migration `2026_11_04_000003_archive_and_zero_legacy_investments`. A aplicação não lê nem grava esses dados.

## Endpoints

Todas as rotas exigem autenticação e limitam o acesso ao usuário do token.

| Método e rota | Uso |
|---|---|
| GET /api/reserve-accounts | Lista itens ativos. Aceita include_archived; com competency, inclui current_balance, previous_balance, delta, is_inherited, note e o status naquela competência. |
| POST /api/reserve-accounts | Cria item com name (com trim) e type opcional (padrão reserve). |
| PUT/PATCH /api/reserve-accounts/{id} | Renomeia e/ou altera active; active exige competency, que define a competência efetiva. |
| PUT /api/reserve-account-balances | Grava os saldos de vários itens na mesma competência, em uma transação de banco. |
| GET /api/monthly-reserves | Lista as competências registradas, cada uma com o resumo financeiro e patrimonial. |
| POST /api/monthly-reserves | Cria ou atualiza (upsert) o registro da competência e suas observações. Responde 201 ao criar e 200 ao atualizar. |
| DELETE /api/monthly-reserves/{id} | Exclui o registro **e os saldos declarados naquela competência** em todos os itens do usuário, em uma transação. |

## Regras únicas (ReserveAccountService)

- **Saldo vigente:** em uma competência X, vale o saldo declarado mais recente com competência ≤ X. Sem declaração própria, `is_inherited` é true. Competências diferentes nunca são somadas.
- **Status vigente:** vale o último ReserveAccountStatusEntry com competência ≤ X. Sem registro, o item está ativo, exceto itens legados com `archive_status_needs_review`, cujo saldo fica fora dos totais (e é sinalizado) até o usuário confirmar a competência do arquivamento.
- Arquivar e renomear gravam status e conta na mesma transação de banco.
- O cálculo é feito uma única vez, com carregamento em lote, e serve tanto à listagem da tela quanto aos totais do dashboard.

## Fluxo da tela

1. O editor carrega os itens da competência escolhida (incluindo arquivados) e, se a competência já estiver registrada, suas observações.
2. Ao salvar, renomeações são enviadas uma a uma, os saldos alterados vão em um único lote e, por fim, o registro da competência é criado ou atualizado. Escolher uma competência já registrada nunca gera erro.
3. Excluir uma competência apaga as observações e os saldos daquele mês; os meses seguintes sem declaração própria voltam a herdar o saldo anterior.

O dashboard reflete qualquer gravação imediatamente (não há cache). Consulte [dashboard.md](dashboard.md) para as fórmulas.
