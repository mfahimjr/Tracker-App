import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { useParams } from 'react-router-dom'
import { ApiError } from '../../api/client'
import { paymentLinksApi } from '../../api/financeExtras'
import { money } from '../../lib/format'
import { GUEST_SUBMIT, GuestLayout } from './GuestLayout'

// Stands in for the Billplz checkout page in simulator mode. "Pay now" makes the server send itself a
// callback signed the way Billplz signs them, so the same verified, once-only path records the payment.
export default function PaymentSimulatorPage() {
  const { bill = '' } = useParams()
  const info = useQuery({ queryKey: ['payment-simulator', bill], queryFn: () => paymentLinksApi.simulator(bill), retry: false })
  const [result, setResult] = useState<string | null>(null)
  const [paying, setPaying] = useState(false)

  async function pay() {
    setPaying(true)
    try {
      const r = await paymentLinksApi.simulatePay(bill)
      setResult(r.outcome === 'recorded' ? 'Payment received. The invoice has been updated.' : r.outcome === 'already_paid' ? 'This bill has already been paid.' : `The payment needs review (${r.outcome}).`)
      await info.refetch()
    } catch {
      setResult('The payment could not be completed. Try again.')
    } finally {
      setPaying(false)
    }
  }

  return (
    <GuestLayout>
      <p className="mb-2 inline-block rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-semibold text-amber-800">Payment simulator · no real money</p>
      <h2 className="text-2xl font-bold tracking-tight">Pay invoice</h2>
      {info.isPending && <p className="mt-4 text-sm text-mu">Loading the bill…</p>}
      {info.isError && (
        <p role="alert" className="mt-4 rounded-lg bg-s2/10 px-3 py-3 text-sm text-s2">
          {info.error instanceof ApiError && info.error.status === 404 ? 'This payment link is not available.' : 'Could not load the bill.'}
        </p>
      )}
      {info.data && (
        <>
          <dl className="mt-4 space-y-1 rounded-lg border border-bd p-4 text-sm">
            <div className="flex justify-between"><dt className="text-mu">Invoice</dt><dd>{info.data.invoice_number}</dd></div>
            <div className="flex justify-between"><dt className="text-mu">Billed to</dt><dd>{info.data.client_name}</dd></div>
            <div className="flex justify-between text-base font-semibold"><dt>Amount</dt><dd>{money(info.data.amount_sen)}</dd></div>
            <div className="flex justify-between"><dt className="text-mu">Status</dt><dd>{info.data.status === 'pending' ? 'Awaiting payment' : info.data.status === 'paid' ? 'Paid' : 'Expired'}</dd></div>
          </dl>
          {result && <p role="status" className="mt-4 rounded-lg bg-acs px-3 py-2 text-sm">{result}</p>}
          {info.data.status === 'pending' && (
            <button type="button" disabled={paying} onClick={() => void pay()} className={GUEST_SUBMIT + ' mt-5'}>
              {paying ? 'Processing…' : `Pay ${money(info.data.amount_sen)} (simulated FPX)`}
            </button>
          )}
        </>
      )}
    </GuestLayout>
  )
}
