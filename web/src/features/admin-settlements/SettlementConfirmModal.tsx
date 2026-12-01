import { useState, type FormEvent } from 'react';
import { adminSettlementsRepository, type AdminSettlementRow } from './adminSettlementsRepository';
import { ApiException } from '../../core/apiException';
import { formatMinor } from '../../core/format';

interface Props {
  row: AdminSettlementRow;
  onClose: () => void;
  onDone: (message: string) => void;
}

export default function SettlementConfirmModal({ row, onClose, onDone }: Props) {
  const [confirmed, setConfirmed] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [isSubmitting, setIsSubmitting] = useState(false);

  const amount = formatMinor(row.amount_minor, row.currency);

  async function handleSubmit(event: FormEvent) {
    event.preventDefault();
    setError(null);
    setIsSubmitting(true);

    try {
      await adminSettlementsRepository.confirm(row.id);
      onDone(`Reversement ${row.reference} confirmé : ${amount} reversés à ${row.supplier_name}.`);
    } catch (e) {
      setError(e instanceof ApiException ? e.message : 'Action impossible.');
    } finally {
      setIsSubmitting(false);
    }
  }

  return (
    <div className="modal-backdrop">
      <form className="modal" onSubmit={handleSubmit}>
        <h2 style={{ margin: 0 }}>Confirmer le reversement</h2>
        <p className="hint">
          {row.reference} · {row.supplier_name} · {amount}
        </p>

        <p className="warning-text">
          À confirmer uniquement une fois le virement effectué auprès du fournisseur. La confirmation est
          irréversible : elle est inscrite au journal financier et le fournisseur est notifié.
        </p>

        <label className="checkbox-line">
          <input type="checkbox" checked={confirmed} onChange={(e) => setConfirmed(e.target.checked)} />
          Je confirme avoir reversé {amount} à {row.supplier_name}
        </label>

        {error && <p className="auth-error">{error}</p>}

        <div className="modal-actions">
          <button type="button" className="btn btn-outline" onClick={onClose}>
            Annuler
          </button>
          <button type="submit" className="btn btn-primary" disabled={!confirmed || isSubmitting}>
            {isSubmitting ? 'Traitement...' : 'Confirmer'}
          </button>
        </div>
      </form>
    </div>
  );
}