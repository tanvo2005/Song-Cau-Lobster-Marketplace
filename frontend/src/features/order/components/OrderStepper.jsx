import { Ban, CheckCircle2 } from 'lucide-react'
import { ORDER_STEPPER_STEPS } from '../constants/orderConstants'

export function OrderStepper({ orderStatus }) {
  if (orderStatus === 'cancelled') {
    return (
      <div className="farm-card" role="status">
        <p className="farm-muted">
          <Ban size={16} aria-hidden="true" focusable="false" /> Đơn hàng đã bị hủy. Tiến trình giao nhận đã dừng lại.
        </p>
      </div>
    )
  }

  const currentIdx = ORDER_STEPPER_STEPS.findIndex((s) => s.key === orderStatus)

  return (
    <ol className="order-stepper" aria-label="Tiến trình thực hiện đơn hàng">
      {ORDER_STEPPER_STEPS.map((step, idx) => {
        const isDone = currentIdx > idx || (currentIdx === ORDER_STEPPER_STEPS.length - 1 && idx === currentIdx)
        const isCurrent = idx === currentIdx && !isDone
        const mod = isDone
          ? ' order-stepper__step--done'
          : isCurrent
            ? ' order-stepper__step--current'
            : ''

        return (
          <li
            key={step.key}
            className={`order-stepper__step${mod}`}
            aria-current={idx === currentIdx ? 'step' : undefined}
          >
            {isDone ? (
              <CheckCircle2 size={16} aria-hidden="true" focusable="false" />
            ) : (
              <span>{idx + 1}.</span>
            )}
            <span>{step.label}</span>
          </li>
        )
      })}
    </ol>
  )
}
