# Contexto geral do projeto

## Visão geral

API Gestão Financeira é uma aplicação com backend Laravel e uma SPA Vue independente. O backend expõe a API JSON em /api; a SPA roda a partir de frontend/index.html e se comunica com a API por HTTP. A rota web / do Laravel ainda serve a view welcome, não a SPA.

| Camada | Tecnologia atual |
|---|---|
| API | Composer PHP constraint ^8.3 (Docker image PHP 8.4), Laravel 13, Laravel Sanctum |
| SPA | Vue 3, TypeScript, Vue Router, Pinia, Axios, Tailwind CSS 4, ApexCharts |
| Build da SPA | Vite 6, configuração em frontend/vite.config.ts |
| Build das views Laravel | Vite 8, configuração na raiz em vite.config.ts |
| Persistência | Eloquent e banco relacional configurado pelo ambiente; Docker Compose fornece MySQL 8 |
| Processamento | Síncrono. Não há filas: config/queue.php fixa o driver sync e não existe worker. |
| Execução local | API Laravel em localhost:8000 e Vite da SPA em localhost:5173 |

## Módulos

Autenticação, Categorias, Transações, Reservas (itens de Reserva e Investimento com saldos por competência) e Dashboard.

O **módulo de cartões está indisponível temporariamente**: todo o código (backend, frontend, rotas e testes) foi removido. As tabelas `cards`, `card_categories`, `card_purchases` e `card_installments` e suas migrations foram mantidas para preservar os dados até uma eventual reativação; nenhum código as lê ou grava.

## Modelos e relações principais

| Modelo | Dados e relações relevantes |
|---|---|
| User | Usuário autenticado; possui categorias, transações, competências de reserva e itens patrimoniais. |
| Category | user_id, name, type (income ou expense); única por usuário, nome e tipo. Possui transações. |
| Transaction | user_id, category_id, description, amount, type, status (paid ou pending), competency (YYYY-MM) e is_recurring. A categoria precisa pertencer ao usuário e ter o mesmo tipo. |
| ReserveAccount | user_id, name, type (reserve ou investment), active e archive_status_needs_review. Item patrimonial; é arquivado, não excluído. |
| ReserveAccountEntry | reserve_account_id, competency, balance e note. Saldo total declarado do item na competência. |
| ReserveAccountStatusEntry | reserve_account_id, competency e active. Competência efetiva de arquivamento ou reativação. |
| MonthlyReserve | user_id, competency e observations. Competência registrada na tela de Reservas. |

Detalhes, restrições e cálculos de cada domínio estão nos contextos específicos:

- [Autenticação](backend/contexts/auth.md)
- [Categorias](backend/contexts/categories.md)
- [Transações](backend/contexts/transactions.md)
- [Reservas e investimentos](backend/contexts/monthly-reserve.md)
- [Dashboard](backend/contexts/dashboard.md)
- [Mapa do frontend](frontend/overview.md)

## Dependências entre módulos

- Transações dependem de uma categoria do mesmo usuário e do mesmo tipo. Categorias com transações não podem ser excluídas nem ter o tipo alterado.
- O dashboard agrega transações (pagas e pendentes) e os saldos vigentes dos itens patrimoniais ativos.
- Saldos de Reservas são declarados; o resultado das transações não altera o patrimônio.
- Não há cache no dashboard: qualquer gravação aparece na consulta seguinte.

## API

Base relativa: /api. Cadastro e login são públicos; as demais rotas exigem auth:sanctum. Logout também exige autenticação e revoga o token atual.

| Área | Rotas e parâmetros principais |
|---|---|
| Autenticação | POST /auth/register, POST /auth/login, POST /auth/logout. |
| Categorias | CRUD em /categories. |
| Transações | CRUD em /transactions; GET exige competency=YYYY-MM. |
| Reservas | GET/POST /reserve-accounts (GET aceita competency e include_archived); PUT /reserve-accounts/{id}; PUT /reserve-account-balances (saldos em lote). |
| Competências de reserva | GET /monthly-reserves; POST /monthly-reserves (upsert por competência); DELETE /monthly-reserves/{id} (remove também os saldos daquela competência). |
| Dashboard | GET /dashboard/analytics com competency e months (2 a 12, padrão 6). |

Erros: recurso inexistente ou de outro usuário responde 404 (RecursoNaoEncontradoException); regra de negócio violada responde 422 (DomainException); ambos são tratados no handler central em bootstrap/app.php.

## Frontend

A SPA inicia em frontend/src/main.ts. Rotas e guards ficam em frontend/src/router; páginas em frontend/src/pages; chamadas HTTP em frontend/src/services; sessão em frontend/src/stores/authStore.ts. Consulte frontend/overview.md para rotas, serviços e componentes atuais.

## Infraestrutura

O Docker Compose do projeto fornece a API, MySQL e Redis. A SPA é executada separadamente pelo Vite e não há serviço de frontend no Compose. Não há worker de fila nem scheduler. Variáveis e credenciais dependem do ambiente; não trate valores exemplificativos como segredos ou configurações universais.
