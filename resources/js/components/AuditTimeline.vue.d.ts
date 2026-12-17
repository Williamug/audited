import type { DefineComponent } from 'vue'

declare const AuditTimeline: DefineComponent<{
  logs?: Record<string, any> | any[] | null
  subjectType?: string | null
  subjectId?: string | number | null
  endpoint?: string
  showValues?: boolean
  perPage?: number
  onPageChange?: (url: string) => void
}>

export default AuditTimeline
