# Admin panel (`/admin`)

The client changes the website's texts and photos at `https://wmpratama.co.id/admin`.
Changes are live as soon as they are saved; no rebuild or deploy is involved.

## For the client

- **Dashboard** lists every page: hero slides, contact details, about, each service, training
  and product, the gallery and the blog. Open one to change its photos and texts.
- **Photos**: *Replace…* uploads a JPG, PNG or WebP. It is shrunk in the browser, then
  re-encoded to WebP (max 2400 px) on the server. *Restore original* puts the old one back.
  A photo used on several pages changes everywhere (the page says where it is used).
- **Added photos** (products, services, training, gallery): extra photos shown after the
  existing ones in the photo viewer or the gallery. Can be reordered and removed.
- **Texts**: edit and press *Save texts*. Clearing a field brings back the original wording.
  A text that appears in several places (for example a feature title shared by products)
  changes in all of them; the form says so.
- **History**: every save keeps the version before it. *Go back to this* restores all texts
  and photos of that moment, including the original website.
- **Admins** / **My account**: add or remove admins, reset their passwords, change your own.

What the panel cannot do (needs a code change and a deploy): add or remove products, services,
training or blog posts; rename them (product models and page names are not editable because they
also drive menus and URLs); change the layout or the menu.

## How it works

The site is a Next.js static export served by Apache on a PHP-only cPanel host, so an edit
cannot trigger a build. Instead:

```
request /about ──.htaccess──> cms/serve.php ──> out/about.html + edits ──> visitor
                                   │
                    cms/manifest.json (what is editable, with the original values; written at build)
                    ~/wmp-cms/content.json (the edits; written by the admin panel)
```

`php/cms/engine.php` applies the edits to the built HTML **and** to the React Server Components
payload (inline in the HTML for hydration, and the `.txt` files used for client-side navigation),
so React never sees a mismatch:

- **Text**: the original value is replaced only where it is a whole text node, a whole attribute
  value or a whole payload string; never inside a longer text. Long payload strings (`T` rows)
  get their byte length recomputed.
- **Photos**: the original `/images/...` path is replaced by the uploaded `/uploads/cms/...` file
  everywhere it appears (new URL, so no stale browser or CDN cache).
- **Added photos**: injected as `window.__WMP_CMS__`; `ImageViewer` and `GalleryGrid` append
  them after mounting (`src/lib/cms.ts`).

Rendered pages are cached in `~/wmp-cms/cache/` per file and edit version. If anything fails,
the page is served exactly as built.

An edit is stored with the original text it replaced (`from`). If a later deploy changes that
text in the code, the old edit no longer matches and is ignored: the code wins.

### Files

| Path | What |
|---|---|
| `php/cms/serve.php` | Front controller for `.html` / `.txt` (also maps Next 16's dotted segment prefetch names onto the exported folders) |
| `php/cms/engine.php` | Applies edits to HTML and flight payloads |
| `php/cms/bootstrap.php` | Paths, JSON storage (atomic writes, history, audit log) |
| `php/cms/admin-lib.php` | Accounts, sessions, CSRF, login throttling, uploads (GD), saving edits |
| `php/cms/cli.php` | `php cms/cli.php user:add <email> <name> <password>`, `user:password`, `user:list`, `check` |
| `php/admin/` | The panel (`index.php`, `admin.css`, `admin.js`) |
| `scripts/cms-manifest.mjs` | Writes `out/cms/manifest.json` from `src/data/catalog.json` and `site.json` |
| `scripts/build-static.mjs` | `next build` → `.htaccess` → copies `php/` into `out/` → manifest |
| `scripts/deploy_cpanel.py` | Deploys `out/` to the cPanel over its API |

To make new content editable, add it to `scripts/cms-manifest.mjs` (a `text()` or `image()`
call in the right section). Texts must come from `src/data/*.json` so the manifest knows the
exact rendered value.

### On the server

```
/home/wmpratam/
├── public_html/            the build (replaced by every deploy, except:)
│   └── uploads/cms/        photos uploaded in the admin (never in the zip)
└── wmp-cms/                outside the web root, created on first use
    ├── users.json          admins (bcrypt)
    ├── content.json        the edits
    ├── history/            previous versions of content.json
    ├── cache/  sessions/  ratelimit/
    └── audit.log           sign-ins and changes
```

The data folder is `../wmp-cms` next to a `public_html` docroot, or `../<docroot>-cms` for any
other docroot (so a test subdomain never touches live data). `WMP_CMS_DATA` overrides it.

**Back up** `~/wmp-cms` and `~/public_html/uploads` together; they are the client's work.

### Security

- Sessions only on `/admin` (`Secure`, `HttpOnly`, `SameSite=Strict`), 4 h idle timeout, ID
  regenerated at sign-in; CSRF token on every form; 8 failed sign-ins per IP per 15 min.
- `cms/` is closed to the web except `serve.php`; data lives outside the web root.
- Uploads: type checked with `getimagesize`, size limits, decoded and re-encoded by GD (nothing
  but pixels survives), random file names, and `uploads/.htaccess` disables script handlers.
- Admin pages: strict CSP, `noindex`, `no-store`, `X-Frame-Options: DENY`.

## Deploy

```sh
subst X: "C:\Users\Farrel's Laptop\Desktop\ncb\Omnity\Wmpratama\Wmpratama"   # webpack fails on the apostrophe
cd X:\ && npm run build:static
CPANEL_PASS=... python scripts/deploy_cpanel.py
```

First deploy only (creates the first admin if `~/wmp-cms/users.json` does not exist):

```sh
CPANEL_PASS=... WMP_ADMIN_PASSWORD=... python scripts/deploy_cpanel.py --admin-email info@wmpratama.co.id
```

## Local test

```sh
npm run build:static
php out/cms/cli.php user:add you@example.com "You" "a-long-password"     # data in ./out-cms
# serve out/ with Apache + PHP (AllowOverride All); send X-Forwarded-Proto: https
# or the .htaccess redirects to https
```
