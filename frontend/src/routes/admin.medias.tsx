import { createFileRoute } from '@tanstack/react-router'
import { AdminCredibility } from '#/features/admin/AdminCredibility'

export const Route = createFileRoute('/admin/medias')({ component: AdminCredibility })
