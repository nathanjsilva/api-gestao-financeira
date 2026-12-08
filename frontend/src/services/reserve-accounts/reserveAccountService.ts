import { getData, httpClient } from '../api/httpClient'

export const reserveAccountService = {
  async list(params) {
    return getData(await httpClient.get('/reserve-accounts', { params }))
  },

  async create(payload) {
    return getData(await httpClient.post('/reserve-accounts', payload))
  },

  async update(id, payload) {
    return getData(await httpClient.put(`/reserve-accounts/${id}`, payload))
  },

  async setEntries(competency, entries) {
    return getData(await httpClient.put('/reserve-account-balances', { competency, entries }))
  },
}
