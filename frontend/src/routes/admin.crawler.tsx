import { createFileRoute } from '@tanstack/react-router'
import { AdminCrawler } from '#/features/admin/AdminCrawler'

export const Route = createFileRoute('/admin/crawler')({ component: Page })

function Page() {
  return (
    <div className="flex max-w-6xl flex-col gap-6">
      <div>
        <h1 className="text-2xl font-semibold tracking-tight">Crawler et sources</h1>
        <p className="mt-1 text-[15px] text-[var(--ink-soft)]">
          Lancez une collecte, testez une source et repérez celles qui ne publient plus. Le catalogue se modifie dans
          <code className="mx-1 rounded bg-[var(--paper-deep)] px-1 text-[13px]">api/config/crawler/sources.json</code>.
        </p>
      </div>
      <AdminCrawler />
    </div>
  )
}
