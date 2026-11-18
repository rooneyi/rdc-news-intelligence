# RDC News Intelligence — frontend

TanStack Start (React + TypeScript) + Tailwind CSS 4 + shadcn/ui.

Talks **only** to the Symfony API (`VITE_API_BASE_URL`). Never call the Python ML service from the browser.

## Setup

```bash
cd frontend
cp .env.example .env
npm install
npm run dev
```

App: [http://localhost:3000](http://localhost:3000)  
API default: `http://127.0.0.1:8080`

## Scripts

| Script | Command |
|--------|---------|
| Dev | `npm run dev` |
| Build | `npm run build` |
| Preview | `npm run preview` |

## Routes

| Path | Role |
|------|------|
| `/` | Landing |
| `/ask` | Public Q&A (`POST /api/v1/checks/stream`) |
| `/admin/login` | Store Bearer token in `sessionStorage` |
| `/admin` | Overview (`GET /api/v1/admin/overview`) |
| `/admin/crawler` | Status + run crawl |
| `/admin/corpus` | Corpus stats |
