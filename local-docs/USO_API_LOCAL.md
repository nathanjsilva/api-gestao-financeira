# Referência local de consumo da API

Esta referência resume a API atual. Para validações completas e fórmulas, consulte docs/fluxograma-arquitetura-aplicacao.md e os Requests em app/Http/Requests.

## Base, autenticação e respostas

Base local: http://localhost:8000/api

Cadastro e login são públicos. As outras rotas abaixo exigem Authorization: Bearer TOKEN e Accept: application/json. A API deriva user_id do token.

Cadastro:

~~~http
POST /auth/register
Content-Type: application/json

{
  "name": "Usuário de exemplo",
  "email": "usuario@example.test",
  "password": "senha-de-exemplo",
  "password_confirmation": "senha-de-exemplo"
}
~~~

Login usa email e password em POST /auth/login. As respostas de cadastro/login têm message e data com id, name, email e token. Cadastro retorna 201; login retorna 200; credenciais inválidas retornam 401. POST /auth/logout revoga o token atual e retorna 200.

Respostas de Resource usam envelope data. Em geral: 200 para consulta/atualização, 201 para criação, 204 para exclusão, 401 sem autenticação, 404 para recurso ausente ou de outro usuário e 422 para validação ou regra de domínio.

Competências usam YYYY-MM. Tipos de categoria e transação: income e expense. Status de transação: paid e pending. Tipos de item patrimonial: reserve e investment.

## Rotas

Todas as rotas usam o prefixo /api.

| Área | Rotas |
|---|---|
| Categorias | GET/POST /categories; GET/PUT/PATCH/DELETE /categories/{id} |
| Transações | GET/POST /transactions; GET/PUT/PATCH/DELETE /transactions/{id} |
| Competências de reserva | GET/POST /monthly-reserves; DELETE /monthly-reserves/{id} |
| Itens de reserva e investimento | GET/POST /reserve-accounts; PUT/PATCH /reserve-accounts/{id} |
| Saldos em lote | PUT /reserve-account-balances |
| Dashboard | GET /dashboard/analytics |

O módulo de cartões está indisponível temporariamente e não tem rotas.

## Categorias e transações

Categoria:

~~~json
{
  "name": "Mercado",
  "type": "expense"
}
~~~

Categorias com transações não podem ser excluídas nem mudar de tipo (422).

Transação:

~~~json
{
  "category_id": 1,
  "description": "Compra do mês",
  "amount": 250.90,
  "type": "expense",
  "status": "paid",
  "competency": "2026-05",
  "is_recurring": false
}
~~~

Store exige todos os campos, inclusive is_recurring. Update aceita campos parciais. A categoria precisa pertencer ao usuário e ter o mesmo tipo da transação. GET /transactions exige competency.

## Reservas e investimentos

Item patrimonial (POST /reserve-accounts); type é opcional, padrão reserve, e não pode ser alterado depois:

~~~json
{
  "name": "Reserva de emergência",
  "type": "reserve"
}
~~~

PUT/PATCH /reserve-accounts/{id} renomeia e/ou arquiva/reativa. active exige competency, que define a partir de quando o novo estado vale. Não há rota de exclusão de item.

Saldos em lote (PUT /reserve-account-balances):

~~~json
{
  "competency": "2026-05",
  "entries": [
    {
      "account_id": 1,
      "balance": 1200.00,
      "note": "Saldo declarado"
    }
  ]
}
~~~

O lote exige pelo menos um item, IDs distintos e itens do usuário; a gravação é atômica. O saldo é o total declarado do item na competência, não uma movimentação. Sem declaração, vale a mais recente anterior.

Competência de reserva (POST /monthly-reserves) é upsert por competência: responde 201 ao criar e 200 ao atualizar.

~~~json
{
  "competency": "2026-05",
  "observations": "Observação do mês"
}
~~~

DELETE /monthly-reserves/{id} remove o registro e também os saldos declarados naquela competência.

## Dashboard

GET /dashboard/analytics exige competency (YYYY-MM) e aceita months de 2 a 12, padrão 6.

Os totais do mês incluem transações paid e pending (a parte pendente aparece em pending_income e pending_expense). Reserva e investimento são as somas dos saldos vigentes dos itens ativos de cada tipo. O dashboard não usa cache: qualquer alteração aparece na consulta seguinte.
