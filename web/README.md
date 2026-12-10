# FolderSync Customer Portal

React + TypeScript + Tailwind SPA backed by the documented Laravel API. All
dashboards, lists and forms read live server data; there are no hardcoded
metrics or fake responses.

## Configuration

Create `.env.local`:

```bash
VITE_API_BASE_URL=http://localhost:8000
```

The Laravel backend must allow this origin (`FRONTEND_URL` and
`SANCTUM_STATEFUL_DOMAINS`). Authentication uses the Sanctum SPA flow:
`/sanctum/csrf-cookie` is requested first, then the CSRF token is sent with
`/api/v1/auth/login` and every state-changing request.

## Commands

```bash
npm install
npm run dev      # http://localhost:5173
npm run build    # type-check + production bundle in dist/
npm test         # Vitest unit tests
npm run lint
```

## Pages

Login, registration, dashboard, subscription plans, subscription management,
payment history, registered computers, Tally backup history, general folder
backup history, restore management, storage usage and account settings.

Billing checkout returns the provider reference (Razorpay order or Stripe
checkout session); payment completion is recorded by signed provider webhooks
and reflected on the payment history and billing event pages.
