import type { DefineComponent } from 'vue'

declare const AuditLogTable: DefineComponent<{
  logs?: Record<string, any> | null
  allActions?: string[]
  allModules?: string[]
  allLevels?: string[]
  filters?: Record<string, any> | any[]
  endpoint?: string
  onFilterChange?: (filters: Record<string, string>) => void
  onPageChange?: (url: string) => void
}>

export default AuditLogTable
