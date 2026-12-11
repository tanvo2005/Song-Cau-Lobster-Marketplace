import {
  AlertCircle,
  Archive,
  CheckCircle2,
  Clock,
  EyeOff,
  FileEdit,
  FileQuestion,
  Lock,
  PauseCircle,
  ShieldCheck,
} from 'lucide-react'

const ICONS = {
  fileQuestion: FileQuestion,
  fileEdit: FileEdit,
  clock: Clock,
  shieldCheck: ShieldCheck,
  alertCircle: AlertCircle,
  checkCircle: CheckCircle2,
  pauseCircle: PauseCircle,
  eyeOff: EyeOff,
  archive: Archive,
  lock: Lock,
}

/**
 * Badge trạng thái dùng chung: luôn kết hợp Chữ + Icon và dùng token màu WCAG AA.
 * @param {{ label: string, tone?: 'neutral' | 'warning' | 'success' | 'danger' | 'mint', icon?: keyof typeof ICONS }} props
 */
export function StatusBadge({ label, tone = 'neutral', icon = 'fileQuestion' }) {
  const IconComponent = ICONS[icon] || FileQuestion

  return (
    <span className={`farm-badge farm-badge--${tone}`}>
      <IconComponent size={14} aria-hidden="true" focusable="false" />
      <span>{label}</span>
    </span>
  )
}
