import { createFileRoute } from '@tanstack/react-router'
import { AdminAlerts } from '#/features/admin/AdminAlerts'

export const Route = createFileRoute('/admin/alerts')({ component: Page })

function Page() {
  return (
    <div className="flex max-w-4xl flex-col gap-6">
      <h1 className="text-2xl font-semibold tracking-tight">Alertes</h1>
      <AdminAlerts />
    </div>
  )
}
