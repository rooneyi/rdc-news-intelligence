import { createFileRoute } from '@tanstack/react-router'
import { AdminCorpus } from '#/features/admin/AdminCorpus'

export const Route = createFileRoute('/admin/corpus')({ component: Page })

function Page() {
  return (
    <div className="flex max-w-4xl flex-col gap-6">
      <h1 className="text-2xl font-semibold tracking-tight">Corpus</h1>
      <AdminCorpus />
    </div>
  )
}
