import { createFileRoute } from '@tanstack/react-router'
import { VeilleDashboard } from '#/features/veille/VeilleDashboard'

export const Route = createFileRoute('/veille')({
  head: () => ({ meta: [{ title: 'Espace veille — RDC News Intelligence' }] }),
  component: VeilleDashboard,
})
