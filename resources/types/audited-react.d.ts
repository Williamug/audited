// Lets TypeScript accept the Audited tags in React components.
import type { DetailedHTMLProps, HTMLAttributes } from 'react'

type AuditedElement<Props = {}> = DetailedHTMLProps<HTMLAttributes<HTMLElement>, HTMLElement> & Props

declare module 'react' {
  namespace JSX {
    interface IntrinsicElements {
      'audited-timeline': AuditedElement<{ src: string }>
      'audited-log-table': AuditedElement
    }
  }
}
