import { createFileRoute } from '@tanstack/react-router'
import { AdminOverview } from '#/features/admin/AdminOverview'

export const Route = createFileRoute('/admin/')({ component: AdminHome })

function AdminHome() {
  return (
    <div className="flex max-w-5xl flex-col gap-6">
      <h1 className="text-2xl font-semibold tracking-tight">Vue d’ensemble</h1>
      <AdminOverview />
    </div>
  )
}
