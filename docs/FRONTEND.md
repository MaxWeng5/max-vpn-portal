# Max VPN friends portal frontend

This is a source-built Vue website/PWA in `frontend/src`. It replaces the
upstream's compiled-only storefront in this working checkout. The untouched
upstream snapshot remains in the sibling `max-vpn-platform-upstream` directory.

## Local workflow

From `frontend/`, run `npm ci` and then `npm run dev`. Vite forwards `/api` and
`/admin-api` to `http://127.0.0.1:8000` by default. Set `VITE_BACKEND_URL` to a
disposable local backend address if needed. `npm run build` writes `frontend/dist`.

The UI covers account registration, pending review, user login, node/traffic
status, subscription-link copying, a locally generated QR, administrator login,
friend-budget overview, plan creation, and applicant approval/rejection.
If node provisioning is not confirmed, the administrator sees a retry action
and the member's subscription controls remain unavailable.
Subscription QR codes contain private subscription tokens. They are generated
in the browser and are never sent to a QR-code service.

Browser forms initialize an `XSRF-TOKEN` cookie through `GET /api/csrf` and
send it back as `X-XSRF-TOKEN` on state-changing requests. The administrator's
former CSRF exemption is removed. User login tokens live in tab-scoped
`sessionStorage`; administrator authentication uses the backend session cookie.

The service worker caches only the static app shell/assets and never caches
`/api/` or `/admin-api/` responses. Do not put subscription tokens in PWA assets
or the manifest. The local preview has not been connected to a real node.
The backend's synthetic feature test now covers registration, pending login
denial, admin approval, mock node confirmation, user login, and subscription
delivery. It does not prove a browser can import the link into Shadowrocket.

## Before public access

- Run a disposable browser/backend/MySQL/3x-ui integration test, including CSRF,
  admin login, review, subscription import and logout.
- Provide a final HTTPS domain and check install behavior on iOS/Android.
- Test mobile subscription import in Shadowrocket. A QR of a HTTPS subscription
  URL may need to be pasted into the client depending on its import flow.
- Add administrator controls for per-user quota/expiry changes before launch.
- Verify actual 3x-ui concurrent-source-IP enforcement; it is not hardware
  device identification.
- Never point this website at the owner's personal sing-box/Reality service.
