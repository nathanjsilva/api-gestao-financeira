import { getData, httpClient } from '../api/httpClient'

export const categoryService = {
  async list() {
    return getData(await httpClient.get('/categories'))
  },

  async create(payload) {
    return getData(await httpClient.post('/categories', payload))
  },

  async update(id, payload) {
    return getData(await httpClient.put(`/categories/${id}`, payload))
  },

  async remove(id) {
    await httpClient.delete(`/categories/${id}`)
  },
}

