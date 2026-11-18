import { createFileRoute, redirect } from '@tanstack/react-router'

// Pas de chatbot sur le web : les questions passent par WhatsApp. Les anciens liens mènent aux articles.
export const Route = createFileRoute('/ask')({
  beforeLoad: () => {
    throw redirect({ to: '/articles' })
  },
})
