// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest'
import { screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { Route, Routes } from 'react-router-dom'
import { renderWithProviders } from '../../test/renderWithProviders'
import { computeCosting } from '../../api/financeExtras'
import PaymentSimulatorPage from './PaymentSimulatorPage'

const state = vi.hoisted(() => ({ status: 'pending' as 'pending' | 'paid', pay: vi.fn() }))

vi.mock('../../api/financeExtras', async (orig) => ({
  ...(await orig<typeof import('../../api/financeExtras')>()),
  paymentLinksApi: {
    simulator: async () => ({ bill_id: 'sim_1', invoice_number: 'INV-00007', client_name: 'Aurora', amount_sen: 50000, status: state.status }),
    simulatePay: async () => {
      state.pay()
      state.status = 'paid'
      return { outcome: 'recorded', status: 'paid' }
    },
  },
}))

describe('Payment simulator', () => {
  it('is labelled as a simulator and pays through the server', async () => {
    renderWithProviders(
      <Routes>
        <Route path="/pay/simulator/:bill" element={<PaymentSimulatorPage />} />
      </Routes>,
      { initialEntries: ['/pay/simulator/sim_1'] },
    )
    expect(screen.getByText('Payment simulator · no real money')).toBeTruthy()
    await userEvent.click(await screen.findByRole('button', { name: /Pay RM 500.00/ }))
    expect(state.pay).toHaveBeenCalledOnce()
    expect(await screen.findByText('Payment received. The invoice has been updated.')).toBeTruthy()
    expect(screen.queryByRole('button', { name: /Pay RM/ })).toBeNull()
  })
})

// Same cases as backend tests/Feature/FinanceIntegrationsTest::test_costing_computes_margin_and_break_even.
describe('costing preview matches the server', () => {
  it('computes contingency, break-even, recommended price and margin', () => {
    const r = computeCosting(
      [
        { section: 'labour', quantity: 10, unit_cost_sen: 100000 },
        { section: 'travel', quantity: 1.5, unit_cost_sen: 10000 },
      ],
      10,
      30,
      2000000,
    )
    expect([r.direct_cost_sen, r.contingency_sen, r.break_even_sen, r.recommended_price_sen, r.gross_profit_sen, r.margin_pct]).toEqual([
      1015000, 101500, 1116500, 1595000, 883500, 44.2,
    ])
  })
})
