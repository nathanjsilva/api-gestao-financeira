# Análise funcional — Jornada do usuário e integração entre módulos

> **Data:** 2026-12-07 · **Commit analisado:** `7aa4e6f` (branch `master`)
> **Natureza:** diagnóstico somente leitura. Nenhum código, banco ou interface foi alterado.
> **Método:** leitura de rotas, controllers, services, requests, migrations, páginas e services do frontend. A aplicação e os testes **não** foram executados; os itens marcados como "deduzido do código" não foram reproduzidos em execução.
> **Documentos relacionados:** [analise-funcional-solid.md](analise-funcional-solid.md), [auditoria-funcional-financeira.md](auditoria-funcional-financeira.md), [auditoria-regras-negocio-integracao.md](auditoria-regras-negocio-integracao.md).

---

## 1. Visão geral

O sistema é composto por uma **API Laravel** e uma **SPA em Vue**. Ele organiza as finanças pessoais por **competência**, ou seja, por mês no formato `YYYY-MM`. Os lançamentos **não têm data do dia**: cada transação pertence apenas a um mês.

A tela mostra 4 módulos no menu ([AuthenticatedLayout.vue](../frontend/src/layouts/AuthenticatedLayout.vue#L14-L35)):

| Menu | Rota | Finalidade |
|---|---|---|
| Dashboard | `/dashboard` | Painel analítico do mês e do período |
| Categorias | `/categorias` | Classificação de receitas e despesas |
| Transações | `/transacoes` | Lançamentos de entrada e saída |
| Reserva | `/reserva-mensal` | Saldos de patrimônio (reservas e investimentos) |

Também existe um **5º módulo, Cartões**, completo no backend (cartões, categorias próprias, compras parceladas, parcelas e dashboard), mas **oculto no frontend**. As rotas dele foram retiradas de [routes.ts](../frontend/src/router/routes.ts) no commit `4ef26fa`, embora as páginas e os nomes de rota continuem no código.

---

## 2. Mapa das funcionalidades existentes

### 2.1 Autenticação

| Funcionalidade | Situação |
|---|---|
| Cadastro (nome, e-mail, senha) | ✅ `POST /auth/register`, faz login automaticamente e leva ao Dashboard |
| Login | ✅ `POST /auth/login`, com limite de tentativas (throttle) |
| Logout | ✅ revoga o token atual |
| Sessão | Token Sanctum salvo no `localStorage`, válido por 24h ([config/sanctum.php](../config/sanctum.php#L17)). Quando a API responde 401, o usuário volta ao login ([httpClient.ts](../frontend/src/services/api/httpClient.ts)) |
| Recuperar senha, editar perfil, trocar senha, excluir conta | ❌ não existem |

**Dados:** usa e-mail e senha, gera um token e grava `user` e `token` no navegador. O nome do usuário aparece no cabeçalho.

### 2.2 Categorias

| Funcionalidade | Situação |
|---|---|
| Criar (nome + tipo Receita/Despesa) | ✅ nome único por usuário e tipo |
| Listar (paginação feita no navegador) | ✅ |
| Editar nome **e tipo** (em modal) | ✅ |
| Excluir | ⚠️ veja a lacuna G2 |

**Finalidade:** é o pré-requisito das transações. Toda transação exige uma categoria do **mesmo tipo** ([TransactionService.php](../app/Services/TransactionService.php)).
**Dados gerados:** `categories(user_id, name, type)`.

### 2.3 Transações

| Funcionalidade | Situação |
|---|---|
| Criar: tipo, categoria (filtrada pelo tipo), descrição, valor, status Pago/Pendente, competência, marca "recorrente" | ✅ |
| Prévia de "Impacto financeiro" (+/−) antes de salvar | ✅ |
| Listar **uma competência por vez** (`competency` é obrigatória na API) | ✅ |
| Filtros por busca na descrição, categoria, tipo, status e recorrência | ✅ mas **todos feitos no navegador**, sobre o mês já carregado |
| Totais do filtro (entradas, saídas, saldo, pagos/pendentes) | ✅ calculados na própria tela |
| "Gastos por categoria" (top 6) e 3 insights locais | ✅ |
| Editar (modal) e excluir (com confirmação) | ✅ |

**Dados gerados:** `transactions(category_id, description, amount, type, status, competency, is_recurring)`. Cada gravação dispara o evento `DadosFinanceirosAlterados`, que invalida o cache do dashboard.

### 2.4 Reserva (patrimônio)

| Funcionalidade | Situação |
|---|---|
| Criar **itens patrimoniais** do tipo Reserva ou Investimento | ✅ o tipo não muda depois |
| Declarar o **saldo total** de cada item na competência, gravado em lote | ✅ snapshot do saldo, não um aporte |
| Herança: se o mês não tem declaração, vale o último saldo conhecido | ✅ |
| Renomear, arquivar e reativar item a partir de uma competência | ✅ |
| Confirmar o arquivamento de itens legados (`archive_status_needs_review`) | ✅ |
| "Registro da competência" (`MonthlyReserve`) com observações | ✅ |
| Histórico por competência com reserva, total guardado, entradas, gastos e saldo final | ✅ |
| Editar ou excluir o registro da competência | ✅ |
| Gráfico de evolução e insights | ✅ |

**Dados:** `reserve_accounts` (os itens), `reserve_account_entries` (saldo por mês), `reserve_account_status_entries` (arquivamento por mês) e `monthly_reserves` (registro do mês com observações; o campo `investimento` é legado e fica sempre em 0).

### 2.5 Dashboard

Consome **um único endpoint**, `GET /dashboard/analytics?competency&months` ([DashboardPage.vue](../frontend/src/pages/dashboard/DashboardPage.vue#L46)), e mostra:

- **7 cards:** entradas realizadas, gastos realizados, saldo restante, resultado projetado (incluindo pendentes), reserva atual, investimento atual e total guardado com a variação patrimonial;
- comparação com o mês anterior e insights automáticos;
- gráfico e ranking de gastos por categoria, mais um heatmap;
- **gastos no cartão por categoria**, vindos do módulo oculto;
- fluxo de caixa e evolução da reserva no período (2 a 12 meses);
- KPIs: médias, melhor e pior mês, saldo médio e previsão de fechamento.

**Regras de cálculo** ([DashboardService.php](../app/Services/DashboardService.php#L163-L174)): os totais "realizados" usam apenas transações **pagas**, e as pendentes aparecem à parte. O patrimônio vem só dos snapshots de Reserva. Há cache de 5 minutos por usuário.

### 2.6 Cartões (oculto)

O backend tem CRUD de cartões, CRUD de categorias de cartão (**independentes** das categorias gerais) e compras à vista ou parceladas, com parcelas geradas automaticamente por competência. Tem também um dashboard próprio, testes e páginas Vue ([CardPurchasesPage.vue](../frontend/src/pages/card-purchases/CardPurchasesPage.vue), [CardsPage.vue](../frontend/src/pages/cards/CardsPage.vue) e [CardCategoriesPage.vue](../frontend/src/pages/card-categories/CardCategoriesPage.vue)), mas **nenhuma dessas páginas é acessível por rota**.

---

## 3. Como os módulos se relacionam

```
                 ┌────────────┐
   Login ──────▶ │  Usuário   │ (isola todos os dados pelo user_id)
                 └─────┬──────┘
        ┌──────────────┼──────────────────────┬──────────────────────┐
        ▼              ▼                      ▼                      ▼
  ┌───────────┐  ┌────────────┐        ┌─────────────┐        ┌──────────────┐
  │Categorias │─▶│ Transações │        │  Reserva    │        │ Cartões      │
  │(obrigat.) │  │ (mês)      │        │ itens+saldos│        │ (oculto)     │
  └───────────┘  └─────┬──────┘        └──────┬──────┘        └──────┬───────┘
                       │ pagas/pendentes      │ snapshots            │ parcelas
                       ▼                      ▼                      ▼
                 ┌──────────────────────────────────────────────────────────┐
                 │                 Dashboard (somente leitura)              │
                 └──────────────────────────────────────────────────────────┘
        Reserva também LÊ transações para mostrar "Saldo final" no histórico.
```

| Dependência | Tipo |
|---|---|
| Transação → Categoria | **Forte**: sem categoria do mesmo tipo, não é possível lançar |
| Dashboard → Transações + Reserva + Cartões | Somente leitura e agregação |
| Histórico da Reserva → Transações | Leitura (entradas, gastos e saldo final do mês) |
| Reserva ↔ Transações | **Nenhuma**: guardar dinheiro não gera transação e vice-versa |
| Cartões ↔ Transações/Categorias | **Nenhuma**: compra no cartão não vira despesa, e a fatura não é paga por transação |

---

## 4. Jornada do usuário (como funciona hoje)

| # | Etapa | O que o usuário faz | Informação usada → gerada → apresentada |
|---|---|---|---|
| 1 | **Cadastro / Login** | Cria a conta ou entra | e-mail/senha → token → redireciona ao **Dashboard** |
| 2 | **Primeiro Dashboard** | Vê tudo zerado | nada → nada → cards em R$ 0, gráficos vazios. **Não há orientação** sobre o que fazer primeiro |
| 3 | **Categorias** | Precisa descobrir sozinho que deve começar por aqui; a conta nasce **sem nenhuma categoria** | nome/tipo → `categories` → lista |
| 4 | **Transações** | Lança entradas e saídas do mês, como pagas ou pendentes | categoria, valor, status, mês → `transactions` → totais e lista do mês |
| 5 | **Reserva** | Cadastra itens (ex.: "Emergência", "Tesouro") e declara os saldos do mês | saldo por item → snapshots + registro do mês → patrimônio e histórico |
| 6 | **Dashboard** | Acompanha o mês e o período | transações + snapshots + parcelas → cards, gráficos, KPIs e insights |
| 7 | **Gerenciamento** | Edita e exclui categorias, transações e registros de reserva | — |
| 8 | **Histórico** | Na tela de Transações, troca de mês e aplica os filtros | **um mês por vez**; não existe consulta por intervalo |
| 9 | **Rotina mensal** | A cada mês, relança manualmente receitas e despesas fixas e atualiza os saldos | "recorrente" é só uma etiqueta, não automatiza nada |

Comparado ao fluxo esperado (Login → Categorias → Transações → Dashboard → Gerenciamento → Histórico), as etapas 1 a 5 **funcionam**. A 6 (Histórico) funciona **parcialmente**: filtra por categoria e tipo, mas o "período" é sempre um mês isolado.

---

## 5. Problemas encontrados

### 5.1 Desconectado

| ID | Problema | Evidência |
|---|---|---|
| D1 | **O Dashboard mostra "Gastos no cartão", mas o usuário não consegue cadastrar compras de cartão**, porque o módulo está oculto. O widget fica sempre vazio ou mostra dados antigos que o usuário não consegue editar | [DashboardPage.vue:150-152](../frontend/src/pages/dashboard/DashboardPage.vue#L150-L152), [routes.ts](../frontend/src/router/routes.ts) |
| D2 | O Dashboard **não tem navegação de detalhe**: clicar numa categoria ou num mês não leva às transações correspondentes. A única ligação entre telas é o menu | não há `RouterLink` nem `router.push` nos componentes do dashboard |
| D3 | **Compras de cartão não geram despesa**, e a fatura não se liga a transações. Mesmo reativado, o cartão seria um orçamento paralelo: o gasto aparece separado e não entra no saldo restante | [.ai/project-context.md](../.ai/project-context.md) |
| D4 | **Reserva e Transações não se comunicam.** Guardar R$ 500 na reserva não registra saída no fluxo, e o saldo declarado não é conferido contra o que sobrou do mês | [.ai/backend/contexts/monthly-reserve.md](../.ai/backend/contexts/monthly-reserve.md) |
| D5 | O **registro do mês** (`MonthlyReserve`) e os **saldos** (snapshots) são independentes. Excluir uma linha do histórico apaga só o registro com as observações: os saldos continuam valendo no Dashboard | [MonthlyReserveService.php](../app/Services/MonthlyReserveService.php) (`excluir`) |

### 5.2 Incompleto

| ID | Problema | Evidência |
|---|---|---|
| I1 | **"Lançamento recorrente" não faz nada além de rotular**: não gera os lançamentos dos meses seguintes nem oferece cópia | `is_recurring` só é lido no filtro e no badge |
| I2 | **Histórico limitado a um mês**: a API exige `competency` e só aceita um mês. Não há busca por intervalo, por exemplo "todas as despesas com Mercado no ano" | [ListTransactionRequest.php](../app/Http/Requests/Transaction/ListTransactionRequest.php) |
| I3 | **Não há ação rápida "marcar como pago"**: para quitar um pendente, é preciso abrir a edição completa | [TransactionsPage.vue](../frontend/src/pages/transactions/TransactionsPage.vue) |
| I4 | A **transação não tem data**, só o mês. Não dá para ordenar por dia, ver vencimentos ou conciliar com o extrato | [migration de transações](../database/migrations/2026_05_17_000004_create_transactions_table.php) |
| I5 | Os saldos declarados **não podem ser apagados pela tela**. A API tem `DELETE /reserve-accounts/{id}/entries/{competência}`, mas o frontend não usa | [reserveAccountService.ts](../frontend/src/services/reserve-accounts/reserveAccountService.ts) (`removeEntry` não é usado) |
| I6 | **Gravação parcial na Reserva** (deduzido do código): ao "Registrar competência" num mês que já tem registro, os saldos são gravados e **depois** a criação do registro falha com "Já existe uma reserva mensal…". O usuário vê erro, mas parte dos dados já foi salva | [MonthlyReserveEditor.vue](../frontend/src/components/reserve/MonthlyReserveEditor.vue) (`handleSubmit`) + [MonthlyReserveService.php](../app/Services/MonthlyReserveService.php) (`criar`) |
| I7 | Itens patrimoniais **não podem ser excluídos**, só arquivados. Isso é intencional, mas um item criado por engano fica para sempre na lista de arquivados | [.ai/backend/contexts/monthly-reserve.md](../.ai/backend/contexts/monthly-reserve.md) |
| I8 | O campo "Período" do Dashboard é um número livre; valores fora de 2–12 só geram erro da API. Além disso, o Dashboard usa um `input type=month` nativo, enquanto as outras telas usam o `BaseMonthPicker` | [DashboardPage.vue:69-70](../frontend/src/pages/dashboard/DashboardPage.vue#L69-L70) |

### 5.3 Inconsistente ou sem sentido no fluxo

| ID | Problema | Impacto |
|---|---|---|
| G1 | **Mudar o tipo de uma categoria** (ex.: de Despesa para Receita) é permitido, mas as transações existentes continuam com o tipo antigo. A categoria passa a ter lançamentos do tipo oposto, e editar uma dessas transações falha até que a categoria seja trocada | Dados incoerentes |
| G2 | **Excluir uma categoria que tem transações** (deduzido do código): a chave estrangeira bloqueia (`restrictOnDelete`), mas o controller só trata `DomainException`. A resposta tende a ser um **erro 500 genérico**, sem explicar que a categoria está em uso. Ver [migration transactions:17](../database/migrations/2026_05_17_000004_create_transactions_table.php#L17) e [CategoryController.php](../app/Http/Controllers/Api/CategoryController.php) | Erro sem orientação ao usuário |
| G3 | **Dois conceitos de "entradas e saídas"**: a tela de Transações soma **pagas e pendentes** ("Tudo que entrou"), enquanto o Dashboard mostra só as **pagas** ("realizadas"). Ver [TransactionsPage.vue:69-71](../frontend/src/pages/transactions/TransactionsPage.vue#L69-L71) e [DashboardService.php:163-166](../app/Services/DashboardService.php#L163-L166) | No mesmo mês, os números divergem |
| G4 | **A tela de Reserva mistura fluxo e patrimônio**: o card "Saldo final" e as colunas Entradas/Gastos repetem dados de transações, e só aparecem nos meses que têm registro de Reserva | Confusão de conceitos |
| G5 | **Duas taxonomias de categoria**: Categorias gerais e Categorias de cartão, sem relação entre si. "Mercado" pode existir nas duas | Cadastro duplicado, análises separadas |
| G6 | **Insights calculados em três lugares, com regras diferentes**: no backend (Dashboard) e no navegador (Transações e Reserva) | Mensagens que podem se contradizer |
| G7 | **Documentação contraditória**: [monthly-reserve.md](../.ai/backend/contexts/monthly-reserve.md) ainda descreve `current_reserve = previous_reserve + remaining_amount`, e a seção de 2026-11 substitui essa fórmula. O código segue a regra nova | Risco para manutenções futuras |

### 5.4 Redundante ou sem uso

| Item | Situação |
|---|---|
| `GET /dashboard/monthly-summary`, `/category-comparison`, `/monthly-evolution`, `/month-comparison` | Existem na API e no `dashboardService.ts`, mas **nenhuma tela os chama**. O Dashboard usa só `/analytics` |
| `/monthly-reserves/{id}/entries` (investimentos legados) | Só leitura; escrita retorna 422. Não é usado pela tela |
| Campo `monthly_reserves.investimento` | Legado, sempre 0 |
| `GET /reserve-accounts/{id}/status-history`, `GET .../entries`, `PUT .../entries/{competência}` | Não são usados pela tela, que grava em lote |
| Páginas, componentes e services de Cartões | Código presente, porém inacessível |

---

## 6. Funcionalidades ausentes para completar a experiência

Em ordem de impacto na jornada:

1. **Onboarding e estados vazios que orientam**: ao entrar sem categorias, sugerir criá-las, ou oferecer um conjunto padrão (Salário, Mercado, Moradia…) no cadastro. Hoje a conta nasce vazia.
2. **Histórico por período**: consultar transações de um intervalo de meses, com filtros no servidor (categoria, tipo, status, texto) e paginação.
3. **Recorrência real**: gerar ou copiar os lançamentos recorrentes para o mês seguinte.
4. **Ação rápida "Pagar"** para lançamentos pendentes.
5. **Navegação de detalhe no Dashboard**: categoria → transações filtradas; mês do gráfico → transações daquele mês.
6. **Exclusão segura de categoria**: mensagem clara ("categoria possui N transações") com opção de reatribuir as transações a outra categoria.
7. **Orçamento ou meta por categoria** (limite mensal com alerta). Os insights já sugerem isso, mas não há base para comparar.
8. **Decisão sobre Cartões**: reativar o módulo integrado ao fluxo (fatura vira despesa) ou retirar o widget do Dashboard.
9. **Ligação entre Reserva e fluxo**: opcional, por exemplo uma "transferência para a reserva" que registra a saída e sugere o novo saldo.
10. **Conta do usuário**: recuperar e trocar senha, editar perfil.
11. **Exportação** (CSV/PDF) do mês ou do período.
12. **Data do lançamento** (dia) ou vencimento, para ordenar e controlar pendências.

---

## 7. Como o fluxo deveria se conectar

```
Cadastro ─▶ Onboarding (categorias padrão + 1º item de reserva)
              │
              ▼
Categorias ─▶ Transações do mês ◀── recorrentes geradas automaticamente
              │   ├─ marcar pendente como pago
              │   └─ (opcional) compra no cartão → parcela vira despesa na fatura
              ▼
Reserva: declarar saldos (com referência ao "sobrou no mês")
              │
              ▼
Dashboard ── clique ─▶ Transações filtradas (categoria / mês)
              │
              ▼
Histórico por período + exportação
```

---

## 8. Resumo do diagnóstico

- **Funciona bem:** autenticação básica, CRUD de categorias e transações, o vínculo obrigatório entre categoria e transação, os saldos patrimoniais com herança e um Dashboard rico com cache e isolamento por usuário.
- **Principais lacunas:**
  - o histórico se limita a um mês;
  - a recorrência é só uma etiqueta;
  - o usuário não recebe orientação no primeiro acesso;
  - o Dashboard não leva às transações de origem.
- **Principais inconsistências:**
  - o widget de cartão aparece no Dashboard, mas o módulo está oculto (D1);
  - "entradas e saídas" são calculadas de formas diferentes nas telas (G3);
  - a Reserva pode gravar parcialmente e depois mostrar erro (I6);
  - mudar o tipo de uma categoria deixa transações incoerentes (G1);
  - excluir uma categoria em uso tende a dar erro genérico (G2).
- **Código sem uso:** 4 endpoints do Dashboard, os endpoints legados de investimento e o frontend inteiro de Cartões.

**Limitações da análise:** todo o diagnóstico vem da leitura do código. A aplicação e os testes não foram executados, e os itens G2 e I6 foram deduzidos do código, sem reprodução. Os testes existentes cobrem Reserva, Cartões e a migração legada; não foram encontrados testes para Categorias, Transações ou Dashboard.
