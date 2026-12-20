import {
  AlertCircle,
  AlertTriangle,
  Archive,
  BadgeCheck,
  Ban,
  CheckCircle2,
  CircleDashed,
  CircleDot,
  Clock,
  Eye,
  EyeOff,
  FileEdit,
  FilePlus2,
  FileQuestion,
  FileSpreadsheet,
  Lock,
  MessageSquare,
  MinusCircle,
  PackageCheck,
  PauseCircle,
  Send,
  ShieldCheck,
  TimerOff,
  Truck,
  XCircle,
} from 'lucide-react'

const ICONS = {
  fileQuestion: FileQuestion,
  fileEdit: FileEdit,
  filePlus: FilePlus2,
  fileSpreadsheet: FileSpreadsheet,
  clock: Clock,
  shieldCheck: ShieldCheck,
  alertCircle: AlertCircle,
  alertTriangle: AlertTriangle,
  checkCircle: CheckCircle2,
  badgeCheck: BadgeCheck,
  pauseCircle: PauseCircle,
  eye: Eye,
  eyeOff: EyeOff,
  archive: Archive,
  lock: Lock,
  send: Send,
  messageSquare: MessageSquare,
  xCircle: XCircle,
  timerOff: TimerOff,
  ban: Ban,
  truck: Truck,
  packageCheck: PackageCheck,
  circleDashed: CircleDashed,
  circleDot: CircleDot,
  minusCircle: MinusCircle,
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
