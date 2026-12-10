import { useApi } from '../hooks/useApi'
import { api } from '../lib/api'
import { formatDate } from '../lib/format'
import type { Payment } from '../types/api'
import { Badge, Card, ErrorState, LoadingState, PageHeader, Table } from '../components/ui'

export function PaymentsPage() {
  const state = useApi<Payment[]>(async () => (await api.payments()).data, [])

  if (state.loading) return <LoadingState />
  if (state.error || !state.data) return <ErrorState message={state.error ?? 'No payments.'} onRetry={state.reload} />

  return (
    <>
      <PageHeader title="Payment history" description="Invoices and payment outcomes recorded by the server." />
      <Card>
        {state.data.length === 0 ? <p className="text-sm text-muted">No invoices have been issued yet.</p> : (
          <Table headings={['Invoice', 'Provider', 'Amount', 'Status', 'Paid at']}>
            {state.data.map((payment) => (
              <tr key={payment.uuid}>
                <td className="py-2 pr-4 font-mono text-xs">{payment.invoice_number}</td>
                <td className="py-2 pr-4">{payment.provider}</td>
                <td className="py-2 pr-4">{payment.amount} {payment.currency}</td>
                <td className="py-2 pr-4"><Badge status={payment.status} /></td>
                <td className="py-2">{formatDate(payment.paid_at)}</td>
              </tr>
            ))}
          </Table>
        )}
      </Card>
    </>
  )
}
