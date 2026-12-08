import { getData, httpClient } from '../api/httpClient'

export const monthlyReserveService = {
  async list() {
    return getData(await httpClient.get('/monthly-reserves'))
  },

  async save(payload) {
    return getData(await httpClient.post('/monthly-reserves', payload))
  },

  async remove(id) {
    await httpClient.delete(`/monthly-reserves/${id}`)
  },
}
