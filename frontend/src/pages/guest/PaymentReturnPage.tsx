import { GuestLayout } from './GuestLayout'

// Where Billplz sends the client after checkout. It confirms nothing by itself: the invoice is
// updated only when Billplz's signed callback reaches the server (master prompt section 13).
export default function PaymentReturnPage() {
  return (
    <GuestLayout>
      <h2 className="text-2xl font-bold tracking-tight">Thank you</h2>
      <p className="mt-3 text-sm text-mu">
        Your payment is being confirmed with the payment provider. You will receive a receipt from Billplz, and Pepper Labs will see the payment
        once it is confirmed. You can close this page.
      </p>
    </GuestLayout>
  )
}
