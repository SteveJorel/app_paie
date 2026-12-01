import { useEffect, useRef, useState } from 'react';
import { adminSettlementsRepository, type AdminSettlementRow } from './adminSettlementsRepository';
import SettlementConfirmModal from './SettlementConfirmModal';
import { ApiException } from '../../core/apiException';
import { formatMinor, formatDateTime } from '../../core/format';

const SETTLEMENT_LABELS: Record<string, string> = {
  pending: 'En attente',
  settled: 'Reversé',
};

const FILTERS: { value: string; label: string }[] = [
  { value: 'pending', label: 'En attente' },
  { value: 'settled', label: 'Reversés' },
  { value: '', label: 'Tous' },
];

function settlementBadgeClass(status: string): string {
  return status === 'settled' ? 'badge-active' : 'badge-pending';
}

export default function AdminSettlementsPage() {
  const [rows, setRows] = useState<AdminSettlementRow[]>([]);
  const [status, setStatus] = useState('pending');
  const [page, setPage] = useState(1);
  const [lastPage, setLastPage] = useState(1);
  const [isLoading, setIsLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [banner, setBanner] = useState<string | null>(null);
  const [selected, setSelected] = useState<AdminSettlementRow | null>(null);
  const latestRequest = useRef(0);

  async function load(targetStatus: string, targetPage: number) {
    const requestId = ++latestRequest.current;
    setIsLoading(true);
    setError(null);
    try {
      const result = await adminSettlementsRepository.list(targetStatus, targetPage);
      if (requestId !== latestRequest.current) return;

      // Dernière ligne de la page confirmée : on revient à la page précédente plutôt que d'afficher une page vide.
      if (result.data.length === 0 && targetPage > 1) {
        await load(targetStatus, targetPage - 1);
        return;
      }

      setRows(result.data);
      setPage(result.current_page);
      setLastPage(result.last_page);
    } catch (e) {
      if (requestId !== latestRequest.current) return;
      setError(e instanceof ApiException ? e.message : 'Connexion impossible.');
    } finally {
      if (requestId === latestRequest.current) setIsLoading(false);
    }
  }

  useEffect(() => {
    load(status, 1);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [status]);

  function handleDone(message: string) {
    setSelected(null);
    setBanner(message);
    load(status, page);
  }

  return (
    <div>
      <div className="toolbar">
        <h1>Reversements</h1>
      </div>

      <div style={{ marginBottom: 16 }}>
        {FILTERS.map((filter) => (
          <button
            key={filter.value || 'all'}
            className={`btn ${status === filter.value ? 'btn-primary' : 'btn-outline'}`}
            onClick={() => {
              setBanner(null);
              setStatus(filter.value);
            }}
          >
            {filter.label}
          </button>
        ))}
      </div>

      {banner && <p className="banner-success">{banner}</p>}
      {error && <p className="auth-error">{error}</p>}

      {isLoading ? (
        <p>Chargement...</p>
      ) : (
        <>
          <table>
            <thead>
              <tr>
                <th>Référence</th>
                <th>Fournisseur</th>
                <th>Montant</th>
                <th>Statut</th>
                <th>Reversé le</th>
                <th>Créé le</th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              {rows.length === 0 && (
                <tr>
                  <td colSpan={7}>Aucun reversement.</td>
                </tr>
              )}
              {rows.map((row) => (
                <tr key={row.id}>
                  <td>{row.reference}</td>
                  <td>{row.supplier_name}</td>
                  <td>{formatMinor(row.amount_minor, row.currency)}</td>
                  <td>
                    <span className={`badge ${settlementBadgeClass(row.status)}`}>
                      {SETTLEMENT_LABELS[row.status] ?? row.status}
                    </span>
                  </td>
                  <td>{formatDateTime(row.settled_at)}</td>
                  <td>{formatDateTime(row.created_at)}</td>
                  <td>
                    {row.status === 'pending' && (
                      <button className="btn btn-outline" onClick={() => setSelected(row)}>
                        Confirmer le reversement
                      </button>
                    )}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>

          <div className="pagination">
            <button className="btn btn-outline" disabled={page <= 1} onClick={() => load(status, page - 1)}>
              ← Précédent
            </button>
            <span>
              Page {page} / {lastPage}
            </span>
            <button className="btn btn-outline" disabled={page >= lastPage} onClick={() => load(status, page + 1)}>
              Suivant →
            </button>
          </div>
        </>
      )}

      {selected && <SettlementConfirmModal row={selected} onClose={() => setSelected(null)} onDone={handleDone} />}
    </div>
  );
}