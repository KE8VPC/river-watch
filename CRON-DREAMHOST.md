# DreamHost background updates — every 10 minutes

In DreamHost Cron Jobs, choose the correct hosting user and set **Minutes: every 10 minutes** (0,10,20,30,40,50), **Hours/Days/Months/Weekdays: every**. Enable locking to prevent overlapping runs. No second task or browser needs to remain open.

Open River Watch as an administrator, then **Alerts & scheduler → Data services**. Copy the cron command shown there after uploading: it includes the installation's actual absolute path and the matching PHP version. Confirm that this PHP CLI version is installed for your host.

Example only — replace the PHP version, user, domain and installation path:

```sh
/usr/local/php84/bin/php /home/YOUR_USER/YOUR_DOMAIN/river/bin/poll.php
```

If configuring a full crontab instead of DreamHost's form:

```cron
*/10 * * * * /usr/local/php84/bin/php /home/YOUR_USER/YOUR_DOMAIN/river/bin/poll.php
```

Keep command output in a private log or use DreamHost's job notification setting during acceptance. A nonzero exit status reports an update/delivery error. Check the application's scheduler health and provider errors after the first runs.

Web and CLI must read the same `config.private.php` and private data path. If using RIVER_DATA_DIR, configure it consistently there. PHP CLI needs the same required extensions. Never put SMTP passwords, application keys or account links in the cron command.

Each run polls configured agencies, handles bounded provider-history work, checks rainfall rules and processes queued account mail and explicitly enabled per-agency operational alert email. Retries and provider limits can delay work. A ten-minute worker schedule does not mean each provider publishes observations every ten minutes. View-only dashboards independently refresh saved data every five minutes.

The package does not install a cron job automatically. This command is for you to install on DreamHost.
