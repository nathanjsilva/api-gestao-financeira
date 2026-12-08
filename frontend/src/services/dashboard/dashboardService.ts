import { getData, httpClient } from '../api/httpClient'

export const dashboardService = {
  async analytics(params, signal?: AbortSignal) {
    return getData(await httpClient.get('/dashboard/analytics', { params, signal }))
  },
}
