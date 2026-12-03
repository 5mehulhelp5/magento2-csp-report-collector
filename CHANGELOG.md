# Changelog

## 1.0.0 - 2026-12-14
- First release.
- Report endpoint `POST /mcspreport/report/index` for `application/csp-report`, `application/reports+json` and `application/json` bodies, up to 20 reports per request.
- Body size cap (64 KB), per-IP rate limit (60 requests a minute) and stored row cap (20,000), all configurable.
- Drops reports for pages outside the store and admin domains, and reports caused by browser extensions (both switchable).
- One row per area, directive, blocked host and page path in `mconnect_csp_report`, with hit counter and first and last seen. Query strings are never stored; IP addresses, browser strings and script samples are not stored.
- Optional runtime switches (off by default) that point the Magento CSP report URI at the endpoint for storefront and admin pages, only where Magento's own Report URI is empty.
- Admin page System > Tools > CSP Reports, grouped by blocked host, with filters, details per host and a ready `csp_whitelist.xml` entry.
- Delete reports per host or all, each with a confirm page.
- Email when a host is blocked on a checkout page for the first time (cron every 10 minutes).
- Daily cron job that deletes rows not seen for 30 days (configurable).
- Errors are written to `var/log/csp_report_collector.log`.
