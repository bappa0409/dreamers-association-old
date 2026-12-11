# cPanel shared hosting deploy

Production is cPanel shared hosting with MySQL. Development stays on SQLite. GitHub Actions builds and tests on PHP 8.3, then publishes a new release directory over SSH. The live document root is not changed until that release has booted and answered a database check.

Nothing in this pipeline deploys until you set the GitHub variable `CPANEL_DEPLOY_ENABLED` to `true`, or you run the workflow yourself and choose **deploy**.

## What the server will look like

```text
/home/CPANEL_USER/dreamers-association/
  releases/
    20261211143000-abc1234def56/
  shared/
    .env
    storage/
    previous_release
  current -> releases/20261211143000-abc1234def56
```

The domain document root, set once in cPanel, is:

```text
/home/CPANEL_USER/dreamers-association/current/public
```

`public_html` is never uploaded to, deleted, or replaced. A new release is uploaded beside the live one. `current` is switched only after PHP can boot that release and `SELECT 1` succeeds on the production MySQL connection. When public cutover is enabled, GitHub then requests `https://your-domain/deploy-release.txt`. If that file is not the new release id, `current` is switched back to the previous release.

The pipeline does not run `migrate`, `migrate:rollback`, `migrate:fresh`, `db:wipe`, or `db:seed`. Migration `down()` methods in this app drop tables. Schema changes stay a manual step.

`route:cache` is not used. `routes/api.php` registers a closure for `POST /api/admin/system/refresh-cache`, and Laravel cannot cache that route file.

## cPanel configuration

Do this as the cPanel user. Root, Docker, and systemd are not required.

1. **SSH Access.** Enable SSH for the account. In **SSH Access**, import or generate an ed25519 key and click **Authorize**. Importing a key without authorizing it will not accept the connection. The shell must be able to run non-interactive `bash`, `mkdir`, `ln`, `mv`, and `rsync`. Normal shell is the one to ask the host for if jailed shell rejects those commands.

2. **PHP 8.3.** In **MultiPHP Manager**, set this domain to PHP 8.3. The binary on cPanel is usually `/usr/local/bin/ea-php83`. Required extensions: `bcmath`, `curl`, `gd`, `intl`, `mbstring`, `mysqlnd` / `pdo_mysql`, `xml`, `zip`.

3. **MySQL.** In **MySQL Databases**, create a database and a user, and grant that user all privileges on that database only. The host in `.env` is `localhost` on typical cPanel accounts. The database name and username usually start with the cPanel username, for example `cpaneluser_dreamers`.

4. **Deploy directory.** Create `/home/CPANEL_USER/dreamers-association/shared`. Do not put this inside `public_html`.

5. **Production `.env`.** Create `/home/CPANEL_USER/dreamers-association/shared/.env` in File Manager or SSH before the first deploy. The deploy aborts if this file is missing, if it is not `DB_CONNECTION=mysql`, or if a command would change it. Start from `.env.example` and set at least:

   ```dotenv
   APP_NAME="Dreamers Association"
   APP_ENV=production
   APP_KEY=base64:generate-this-once-and-keep-it
   APP_DEBUG=false
   APP_URL=https://your-domain.example

   DB_CONNECTION=mysql
   DB_HOST=localhost
   DB_PORT=3306
   DB_DATABASE=cpaneluser_dreamers
   DB_USERNAME=cpaneluser_dreamers
   DB_PASSWORD=the-database-user-password

   SESSION_DRIVER=database
   QUEUE_CONNECTION=database
   CACHE_STORE=database
   ```

   Generate `APP_KEY` once, on your machine, with `php artisan key:generate --show`. Do not generate a new key on later deploys. Sessions, cache, and the queue use MySQL, so those tables have to exist already. Push notification credentials, if you use them, stay in this file and in `shared/storage/app/firebase/service-account.json`.

6. **Document root.** In **Domains**, set the domain's document root to `/home/CPANEL_USER/dreamers-association/current/public`. Do this only when you are ready for the domain to serve the new app. Until then the existing `public_html` site keeps serving traffic, because the pipeline never writes there.

7. **Cron.** cPanel has no systemd unit for this account. In **Cron Jobs**, run the scheduler every minute:

   ```text
   * * * * * /usr/local/bin/ea-php83 /home/CPANEL_USER/dreamers-association/current/artisan schedule:run >> /home/CPANEL_USER/dreamers-association/shared/storage/logs/scheduler.log 2>&1
   ```

   The app queues work in MySQL. Add a second cron only after the `jobs` table exists:

   ```text
   * * * * * /usr/local/bin/ea-php83 /home/CPANEL_USER/dreamers-association/current/artisan queue:work --stop-when-empty --max-time=50 --tries=1 >> /home/CPANEL_USER/dreamers-association/shared/storage/logs/queue.log 2>&1
   ```

8. **First schema.** For an empty production database, open SSH yourself and run `php artisan migrate --force` from `current` after you have read the migrations. Do not run `migrate:rollback`, `migrate:fresh`, `migrate:refresh`, or `db:wipe`. Those are not part of this workflow.

## GitHub configuration

Repository secrets:

| Secret | Value |
| --- | --- |
| `CPANEL_SSH_HOST` | SSH hostname shown in cPanel, or the server IP |
| `CPANEL_SSH_USER` | cPanel username |
| `CPANEL_SSH_PRIVATE_KEY` | Private key whose public key is authorized in cPanel |
| `CPANEL_SSH_KNOWN_HOSTS` | One or more lines from `ssh-keyscan -p PORT -H your-ssh-host` |

Repository variables:

| Variable | Value |
| --- | --- |
| `CPANEL_DEPLOY_PATH` | `/home/CPANEL_USER/dreamers-association` |
| `CPANEL_SSH_PORT` | SSH port. Use `22` unless cPanel shows another port |
| `CPANEL_PHP_BIN` | Optional. `/usr/local/bin/ea-php83` if it is not on `PATH` |
| `CPANEL_HEALTHCHECK_URL` | `https://your-domain.example` with no path |
| `CPANEL_DEPLOY_ENABLED` | `true` only when a push to `main` should deploy. Leave it unset until then |
| `CPANEL_PUBLIC_CUTOVER` | `true` only after the domain document root points at `current/public` |

`CPANEL_DEPLOY_ENABLED` and `CPANEL_PUBLIC_CUTOVER` are the approval switches. A push to `main` runs tests either way. It uploads a release only when `CPANEL_DEPLOY_ENABLED` is `true`. It checks the public URL, and rolls `current` back if that check fails, only when `CPANEL_PUBLIC_CUTOVER` is `true`.

You can also open **Actions**, run **Test and cPanel deploy**, and choose **deploy** or **rollback**. That manual run is the explicit approval to touch the server. Rollback does not build a release and does not change `.env` or MySQL. It points `current` at the previous directory.

## Order to use the first time

1. Finish the cPanel steps above, including `shared/.env`, and add the secrets and path variables.
2. Leave `CPANEL_DEPLOY_ENABLED` unset. Leave the domain on its current document root if a site is already live.
3. Run the workflow manually and choose **deploy**. The job builds, runs the test suite, uploads a release, and switches `current` only after the in-process MySQL check passes.
4. Visit the release with SSH if you want to inspect it: `readlink current`.
5. When you approve the cutover, change the domain document root to `current/public`.
6. Set `CPANEL_PUBLIC_CUTOVER` to `true` and request `https://your-domain.example/deploy-release.txt`. The body is the release id.
7. Set `CPANEL_DEPLOY_ENABLED` to `true` only if later pushes to `main` should deploy on their own.

Disk space stays bounded to five releases plus the live release and the previous one. Shared uploads, logs, fonts, and the Firebase service-account file live under `shared/storage` and are not replaced.
