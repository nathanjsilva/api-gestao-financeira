# Visão do sistema financeiro

## Escopo

Este arquivo é um resumo local da implementação. As regras normativas estão em AGENTS.md; para detalhes atualizados, consulte README.md, docs/fluxograma-arquitetura-aplicacao.md e os contextos em .ai/.

## Componentes

- Backend: Laravel 13, Sanctum, Eloquent e API JSON em /api.
- Frontend: SPA Vue 3 com TypeScript em frontend/.
- Persistência: banco configurado pelo ambiente; Docker Compose fornece MySQL 8.
- Cache: Laravel configurável (sessões e limites de requisição). O Compose fornece Redis, mas config/cache.php usa database como padrão. O dashboard não usa cache.
- Processamento síncrono: não há filas nem worker.
- Docker Compose sobe app, db e redis; a SPA é executada separadamente pelo Vite.

A rota web / retorna a view welcome do Laravel. Ela não publica a SPA.

## Arquitetura da API

~~~text
routes/api.php
→ middleware da API e auth:sanctum nas rotas privadas
→ Form Request
→ Controller
→ Service
→ Repository
→ Model Eloquent
→ banco

Controller → Resource ou resposta JSON direta
~~~

O cliente Vue chama a API por services de módulo e pelo httpClient compartilhado. O ID do usuário é obtido da autenticação no backend. Não envie nem use user_id do cliente como autoridade.

## Módulos

- Autenticação: cadastro, login, logout e tokens pessoais Sanctum.
- Categorias gerais: categorias income/expense para transações.
- Transações: registros por competência; paid e pending são ambos incluídos nos agregados.
- Reservas: itens de reserva e de investimento com saldo total declarado por competência e competências registradas com observações.
- Dashboard: transações (pagas e pendentes) e saldos vigentes dos itens ativos, calculados a cada consulta.

O módulo de cartões está indisponível temporariamente: o código foi removido e as tabelas foram mantidas no banco apenas para preservar os dados.

## Fórmulas implementadas

~~~text
saldo do mês = entradas - gastos (pagas e pendentes)
reserva = soma dos saldos vigentes dos itens reserve ativos na competência
investimento = soma dos saldos vigentes dos itens investment ativos na competência
total guardado = reserva + investimento
~~~

O saldo declarado não é uma movimentação. Sem declaração na competência consultada, herda-se a declaração anterior. Arquivar um item retira seu saldo a partir da competência informada no arquivamento. O saldo do mês não altera o patrimônio.

## Fonte de verdade do comportamento

- Rotas: routes/api.php e routes/web.php.
- Banco: database/migrations.
- Backend: app/Http, app/Services, app/Repositories e app/Models.
- Frontend: frontend/src/pages, services, router e stores.
- Regras universais: AGENTS.md.
- Diagramas e contratos: docs/fluxograma-arquitetura-aplicacao.md.