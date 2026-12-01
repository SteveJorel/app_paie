import { apiClient } from '../../core/apiClient';
import { extractPaginated, type Paginated } from '../../core/pagination';

export interface AdminSettlementRow {
  id: number;
  reference: string;
  status: string; // pending | settled
  currency: string;
  amount_minor: number;
  settled_at: string | null;
  created_at: string;
  supplier_name: string;
}

export const adminSettlementsRepository = {
  async list(status: string, page: number): Promise<Paginated<AdminSettlementRow>> {
    const params = new URLSearchParams({ page: String(page) });
    if (status) params.set('status', status);

    const response = await apiClient.get(`/admin/settlements?${params.toString()}`);
    return extractPaginated<AdminSettlementRow>(response);
  },

  // Enregistre que le reversement a bien été effectué : irréversible côté serveur.
  async confirm(id: number): Promise<void> {
    await apiClient.post(`/admin/settlements/${id}/confirm`, {});
  },
};