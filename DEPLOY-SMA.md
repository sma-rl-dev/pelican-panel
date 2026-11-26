# Pelican Panel Tester Environment

Fork-owned deployment baseline. Canonical fork:
`https://github.com/sma-rl-dev/pelican-panel` (branch `tester-env-baseline`).
Upstream: `https://github.com/pelican/panel` at v1.0.0-rc.4
(`cb455ada1b789779574dc1ed8adff29bda516ad5`).
Submodule: `apps/pelican-panel` in the training corpus.

## Quick Start

```bash
./tester-env deploy    # Build image from Dockerfile.dev, start panel, migrate, create admin
./tester-env seed      # Run deterministic TesterEnvSeeder baseline (panel-side, no Wings)
./tester-env verify    # Assert panel answers HTTP 200/302 with app content + seed counts
./tester-env reset     # Remove containers and project volumes (image preserved)
./tester-env stop      # Stop containers, preserving volumes
./tester-env status    # Container state, URL, credentials
./tester-env logs      # Tail container logs
```

Options: `--run-id <id>` (isolates containers/volumes via compose project name;
never baked into the image name), `--port <port>` (default 8280).
`IMAGE_TAG` (set by `scripts/rl-env` to a content-addressed tag) is honoured;
manual runs default to `tester-env-pelican-panel:dev`.

## Deployment

- **Baseline:** v1.0.0-rc.4, commit `cb455ada1b789779574dc1ed8adff29bda516ad5`
  (latest GitHub Release, published 2026-11-19; no stable v1.0.0 exists, the
  whole v1.0.0 line is beta/rc, so the newest rc is the production-ready state).
  Pinned by SHA because tag refs are mutable. `main` HEAD (53d487b0) is past
  the tag with unreleased work, so the tag SHA is pinned, not a branch.
- **Dockerfile:** `Dockerfile.dev` (self-contained: `php:8.5-fpm-alpine` base +
  composer install + `node:22-alpine` yarn install/yarn build, same
  entrypoint/supervisor/Caddy layout as production). The production Dockerfile
  is avoided: it pulls stages from `localhost:5000/base-php` (CI-built via
  `Dockerfile.base` and a local registry dance).
- **Topology:** single container, SQLite (`DB_CONNECTION=sqlite`, `MAIL_DRIVER=log`).
  Caddy serves :80 internally, host `${PORT:-8280}` -> container 80,
  `BEHIND_PROXY=true`. Volumes `pelican-panel-data` (`/pelican-data`: sqlite +
  `.env` + storage + plugins) and `pelican-panel-logs`. Optional
  `compose-full-stack.yml` (MariaDB 10.11 + Redis) is not used.
- **Installer bypass (no web wizard):** `APP_INSTALLED=true` in compose env +
  `php artisan migrate` on boot (entrypoint does this when installed) +
  non-interactive admin via `php artisan p:user:make
  --email/--username/--password/--admin` flags. The wizard's egg-import step is
  network-dependent (GitHub) and must not be the deploy path.
- **Reset:** `compose down -v` (drops sqlite + `.env` + storage + logs).
  No paid service, no license key, no random first-run password.
- **Browser-origin contract:** `APP_URL` defaults from `TESTER_ENV_BROWSER_ORIGIN`
  (bridge gateway + port, exported by `scripts/rl-env`), falling back to
  `http://localhost:$PORT` for manual runs.
- **Wings exclusion:** no live Wings daemon in the test loop; server runtime
  oracles (console output, power actions, live file manager via Wings websocket)
  are excluded. Panel-side admin/client CRUD, filters, permissions, schedules,
  webhooks, plugins and activity-log oracles do not need Wings (server lists
  tolerate unreachable nodes since rc.3/rc.4).

## Deterministic Setup

Fixed `APP_KEY` in the CLI/compose so encrypted values survive resets/rebuilds.

- Login: `admin@example.com` / `Tester-env-Password-123` (root admin)
- Seed: `database/Seeders/TesterEnvSeeder.php` (idempotent,
  `firstOrCreate`/`updateOrCreate` by natural keys). Theme: *PixelForge
  Hosting*, a small game-hosting company (Minecraft + Node.js) across two regions.
- Post-seed hardening (`tester-env seed`): `permission:cache-reset` (deploy-phase
  CLI boots can warm `spatie.permission.cache` from a pre-seed database; flush
  it after seeding) followed by a readiness gate asserting the admin nav
  decision inputs (admin exists, `isRootAdmin`, `can('viewList role')`, 2 roles,
  admin pivot present) and a nav probe rendering GET /admin through the real
  HTTP kernel as the admin and asserting the Roles/Users links are present.
  Either failure aborts `seed` non-zero so the run is retried as a deploy error
  instead of burning an agent episode on an empty-sidebar stack.
- Seed manifest: `scenarios/pelican-panel/seed.manifest.json` in the corpus.
- Seeded state: 5 users (2 root admins), 2 nodes (EU Central, US East) with
  6 allocations, 2 eggs (Minecraft Java, Node.js App) with variables,
  4 servers (Creative Plots, Node API Backend, Survival SMP healthy;
  Suspended Lobby suspended), 2 schedules (Nightly Restart active daily
  04:00 UTC; Weekly Backup inactive Sun 02:30 America/New_York), 2 subusers,
  1 database host (Shared MySQL) + 1 database (s48_survival), 2 roles
  (Root Admin, Support Agent). All seed passwords `Tester-env-Password-123`.
- Determinism proven: two consecutive seeds on one volume plus one full
  reset -> deploy -> seed cycle produced identical counts/names; `verify`
  prints the same counts.

## Evidence

- Build: `.work/prospects/pelican-panel` at v1.0.0-rc.4 built from
  `Dockerfile.dev` into `tester-env-pelican-panel:dev` (553MB); `curl /` ->
  302 to `/login`; installer bypass + `p:user:make` proven; reset (`down -v`)
  + deploy reproduced the stack on the cached image.
- Browser: login at `:8280/login` as admin succeeded; admin created then
  deleted a node, ending at a "No Nodes" empty state (state-changing assertion).
- Seed UI oracles (for browser-checker): admin login; `/admin/servers` shows
  the 4 servers incl. suspended badge; `/admin/nodes` shows 2 nodes;
  schedules/subusers/databases on server pages.
