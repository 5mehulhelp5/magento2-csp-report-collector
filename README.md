# Magento 2 CSP Report Collector

Free Magento 2 module from M-Connect Media. It receives Content Security Policy violation reports from your shoppers' browsers, stores them in your own database grouped by blocked host, shows them under System > Tools > CSP Reports with a ready `csp_whitelist.xml` entry, and emails you when a new host is blocked on checkout.

- Product page: [mconnectmedia.com/magento-2-csp-report-collector.html](https://www.mconnectmedia.com/magento-2-csp-report-collector.html)
- Background and manual checks: [Magento CSP violation reports](https://www.mconnectmedia.com/blog/magento-csp-violation-reports/)

## The problem

Since Magento 2.4.7 (and the 2.4.6-p6, 2.4.5-p8 and 2.4.4-p9 security releases) the checkout runs its Content Security Policy in restrict mode. If a script, frame or image comes from a host that is not whitelisted, the shopper's browser blocks it. When that host is your payment provider's new CDN or a tag your marketing team added, a button stops working and the only trace is a message in a browser console you will never see.

Browsers can send a report for every blocked item. Magento has a Report URI field for that (Stores > Configuration > Security > Content Security Policy (CSP) > Mode), and it adds `report-uri` and `report-to` to the header when the field is filled. But Magento ships nothing that receives the reports. You need a hosted reporting service, or you write your own endpoint.

PCI DSS 4.0.1 also asks you to know which scripts run on payment pages. Reports of what the browser blocked on checkout are part of that picture.

## What this module does

- **Report endpoint.** `POST /mcspreport/report/index` on your store domain accepts both formats browsers use: `application/csp-report` (the `report-uri` format, used by Firefox) and `application/reports+json` (the Reporting API format that Chrome and Edge send to `report-to`). Up to 20 reports per request.
- **Limits.** Bodies over 64 KB get HTTP 413. Each IP address can send 60 requests a minute; extra requests get a 204 answer and are not stored. The count lives in the Magento cache without locking, so many requests sent in parallel can get past the limit. The table holds at most 20,000 rows; after that only counters of existing rows go up. All three are settings.
- **Filters.** Reports for pages outside your store and admin domains are dropped, and so are reports caused by browser extensions (`chrome-extension://`, `moz-extension://` and similar). Both filters can be switched off.
- **Dedupe.** One row per area (storefront or admin), directive, blocked host and page path, with a hit counter and first and last seen times. Query strings and fragments are cut from every URL before storing. IP addresses, browser strings and script samples are not stored.
- **Report URI option.** Two switches, off by default, make Magento's CSP header point at this endpoint for storefront pages and admin pages. They apply only where the Magento Report URI is empty, so a value you set yourself always wins, and they write no configuration. Admin reports are sent to the default store view with `area/admin` in the path.
- **Admin page.** System > Tools > CSP Reports lists one line per blocked host: directives, area, number of pages, total hits, first and last seen, and whether it was blocked on checkout. Filter by host, area or checkout only, 50 hosts per page. The page also shows where reports currently go.
- **Whitelist entry.** The details page of a host lists every row and builds the `csp_whitelist.xml` entry for it, using the policy ids Magento accepts (`script-src-elem` maps to `script-src`, `worker-src` to `child-src`, and so on). For `inline` and `eval` it explains why a host entry cannot help.
- **Alert email.** A cron job every 10 minutes emails you when a host is blocked on a checkout page for the first time. A storefront page counts as checkout when its path contains `/checkout` (a setting). Each host alerts once; one email per run lists up to 50 hosts.
- **Cleanup.** A daily cron job deletes rows not seen for 30 days. You can delete the reports of one host, or all reports, from the admin. Both go through a confirm page.

Errors are caught and written to `var/log/csp_report_collector.log`. The endpoint never touches your storefront pages: it is a separate request the browser sends in the background.

<!-- mcm-screenshots:start -->
## Video guide

[![Csp Report Collector for Magento 2 video guide](docs/guide-poster.jpg)](docs/guide.mp4)

Click the image to watch the video guide (MP4).

## Screenshots

![Csp Report Collector for Magento 2: One line per blocked host](docs/csp-reports-grid.png)
*One line per blocked host* Browser CSP reports land in your own database, grouped by host with the directive, pages, hits and dates. Hosts blocked on checkout are marked, since that is where a card skimmer would load.

![Csp Report Collector for Magento 2: Host details and a ready whitelist entry](docs/csp-host-details-whitelist.png)
*Host details and a ready whitelist entry* See the blocked URL, the page and the script that tried to load it. If the host is yours, a developer can copy the csp_whitelist.xml entry as it is.

![Csp Report Collector for Magento 2: Only hosts blocked on checkout](docs/csp-checkout-filter.png)
*Only hosts blocked on checkout* Tick Checkout pages only to see the hosts that tried to load on checkout. An unknown host here deserves a look the same day.

![Csp Report Collector for Magento 2: Settings](docs/csp-settings.png)
*Settings* Switch on this endpoint as the Report URI for storefront or admin pages, without editing any CSP config yourself. Size, rate and storage limits keep the table small.

![Csp Report Collector for Magento 2, step by step](docs/flow.gif)

<!-- mcm-screenshots:end -->

## What it does not do

- It does not change your CSP. No policy, mode or whitelist is edited, and it never writes `csp_whitelist.xml`. The entry it builds is for a developer to review and add to a module.
- It does not decide whether a host is safe. A blocked host on checkout can be a forgotten tag or a card skimmer that CSP stopped. A person on your team has to look.
- It cannot collect reports that browsers do not send. Some privacy add-ons block reports, and pages served from Varnish or a CDN keep the old CSP header until that cache is purged.
- With the Report URI switches off and no Report URI set in Magento, no reports arrive. The module tells you so on the admin page.
- If the store sits behind a proxy or CDN that Magento does not trust for the client IP, every report shares one IP address and the rate limit applies to all of them together. Raise the limit or set up the real client IP first. When you set the client IP header, also pass the exact IP addresses of your proxies as `trustedProxies` to `Magento\Framework\HTTP\PhpEnvironment\RemoteAddress` (ranges are not supported). With only `alternativeHeaders` set, Magento uses the first address in `X-Forwarded-For`, which any visitor can fake, so the report rate limit can be bypassed. Block direct access to the web server too, or a visitor can skip the proxy and send the header themselves.
- The endpoint is public, as any CSP report endpoint must be. The size cap, rate limit, row cap and domain filter keep junk out, but someone could still send fake reports for your own domain. Read reports as hints.
- After the purge removes a host's rows, the same host on checkout alerts again.
- Nothing is sent to any outside server.

## Settings

Stores > Configuration > M-Connect Media > CSP Report Collector. All settings are global (default scope).

| Setting | Config path | Default |
|---|---|---|
| Enabled | `mconnect_csp_report_collector/general/enabled` | `1` |
| Use as Report URI: Storefront Pages | `mconnect_csp_report_collector/report_uri/storefront` | `0` |
| Use as Report URI: Admin Pages | `mconnect_csp_report_collector/report_uri/admin` | `0` |
| Maximum Report Size (KB) | `mconnect_csp_report_collector/collect/max_body_kb` | `64` |
| Requests per IP per Minute (0 = no limit) | `mconnect_csp_report_collector/collect/rate_limit` | `60` |
| Maximum Stored Rows | `mconnect_csp_report_collector/collect/max_rows` | `20000` |
| Only Accept Reports for Store Domains | `mconnect_csp_report_collector/collect/own_domains_only` | `1` |
| Ignore Browser Extension Reports | `mconnect_csp_report_collector/collect/ignore_extensions` | `1` |
| New Host on Checkout Alert: Enabled | `mconnect_csp_report_collector/alert/enabled` | `1` |
| Send Alerts To (comma separated) | `mconnect_csp_report_collector/alert/recipients` | empty, uses the General Contact email |
| Email Sender | `mconnect_csp_report_collector/alert/sender` | `general` |
| Checkout Page Paths | `mconnect_csp_report_collector/alert/checkout_paths` | `/checkout` |
| Keep Reports For (Days) | `mconnect_csp_report_collector/log/retention_days` | `30` |

With Enabled set to No, the endpoint answers 404, nothing is stored, the Report URI switches do nothing and both cron jobs do nothing. With the alert switched off, the cron job marks pending checkout rows as handled, so switching it on later does not send a backlog.

The admin page and the delete action have their own role resources (`Mconnect_CspReportCollector::reports` and `Mconnect_CspReportCollector::delete`).

### Pointing Magento at the endpoint by hand

If you prefer a stored setting over the runtime switches, enter the endpoint in Magento's own fields:

```bash
bin/magento config:set csp/mode/storefront/report_uri https://www.example.com/mcspreport/report/index/
bin/magento config:set csp/mode/admin/report_uri https://www.example.com/mcspreport/report/index/area/admin/
bin/magento cache:flush
```

The checkout has its own field (`csp/mode/storefront_checkout_index_index/report_uri`). When it is empty, the storefront value is used. Purge Varnish or your CDN afterwards so cached pages get the new header.

## Requirements

| | |
|---|---|
| Magento | Open Source or Adobe Commerce 2.4.4 or later |
| Tested on | 2.4.8 and 2.4.9 |
| PHP | 7.4 or later (any version your Magento release supports) |
| Modules | `Magento_Csp`, `Magento_Backend`, `Magento_Config`, `Magento_Email`, `Magento_Store` |

Magento cron must run for the alert and the cleanup. Magento must be able to send email for the alert.

## Install with Composer

```bash
composer config repositories.magento2-csp-report-collector vcs https://github.com/mcsventures/magento2-csp-report-collector
composer require mconnect/module-csp-report-collector:^1.0
bin/magento module:enable Mconnect_CspReportCollector
bin/magento setup:upgrade
bin/magento setup:di:compile        # production mode only
bin/magento cache:flush
```

## Install manually

Copy the repository contents to `app/code/Mconnect/CspReportCollector`, then run the same `bin/magento` commands as above.

## Check that it works

1. Confirm the module and its table:

```bash
bin/magento module:status Mconnect_CspReportCollector
mysql -e "SHOW CREATE TABLE mconnect_csp_report\G" your_database
```

2. Send a test report the way Firefox does. Use your own store domain in both places:

```bash
curl -i -X POST https://www.example.com/mcspreport/report/index/ \
  -H "Content-Type: application/csp-report" \
  --data '{"csp-report":{"document-uri":"https://www.example.com/checkout/","effective-directive":"script-src-elem","blocked-uri":"https://test-host.example.net/x.js","disposition":"enforce"}}'
```

The answer is `HTTP/1.1 204 No Content`. Open **System > Tools > CSP Reports**: `test-host.example.net` is listed with Checkout set to Yes. Its details page shows the `csp_whitelist.xml` entry.

3. Switch on **Use This Endpoint as Report URI > Storefront Pages**, flush the cache and look at the header of any storefront page:

```bash
curl -sI https://www.example.com/ | grep -i -E "content-security-policy|report-to"
```

The CSP header now ends with `report-uri https://www.example.com/mcspreport/report/index/; report-to report-endpoint;` and a `Report-To` header carries the same URL.

4. Wait for the next run of the `mconnect_csp_report_collector_alert` cron job (every 10 minutes). You can check that it ran with:

```bash
mysql -e "SELECT status, executed_at, messages FROM cron_schedule WHERE job_code = 'mconnect_csp_report_collector_alert' ORDER BY schedule_id DESC LIMIT 3" your_database
```

You get one "CSP blocked 1 new host(s) on checkout" email for the test host. Delete the test host from its details page when you are done.

Times in the table are UTC; the admin page shows them in your store time zone.

## Uninstall

```bash
bin/magento module:disable Mconnect_CspReportCollector
composer remove mconnect/module-csp-report-collector
bin/magento setup:upgrade
bin/magento cache:flush
```

If you set Magento's Report URI to this endpoint by hand, clear it first (empty the Report URI fields under **Stores > Configuration > Security > Content Security Policy (CSP) > Mode** for storefront and admin, then flush the cache), or browsers keep posting to a URL that now returns 404. If the `mconnect_csp_report` table is still there and you do not need the reports, drop it with `DROP TABLE mconnect_csp_report;`.

## Need help with your store?

This module is free under the MIT license and comes without warranty. Report problems in [GitHub issues](https://github.com/mcsventures/magento2-csp-report-collector/issues).

M-Connect Media builds and maintains Magento 2 stores and extensions. If a blocked host on checkout is one nobody recognises, or you want your payment pages reviewed for PCI DSS script rules, see our [Magento security audit](https://www.mconnectmedia.com/magento-security-audit). For help keeping the whitelist current through upgrades, see our [Magento support services](https://www.mconnectmedia.com/magento-support-services), or [contact us](https://www.mconnectmedia.com/contact).

Want the alerts in Slack, or reports pushed to your SIEM? Our [Magento module development](https://www.mconnectmedia.com/magento-module-development) team can add that.

## More free extensions from M-Connect Media

- Payflow Guard: [GitHub](https://github.com/mcsventures/magento2-payflow-guard), [product page](https://www.mconnectmedia.com/magento-2-payflow-guard.html)
- Security Headers: [GitHub](https://github.com/mcsventures/magento2-security-headers), [product page](https://www.mconnectmedia.com/magento-2-security-headers.html)
- CMS Script Watch: [GitHub](https://github.com/mcsventures/magento2-cms-script-watch), [product page](https://www.mconnectmedia.com/magento-2-cms-script-watch.html)
- Media Webshell Guard: [GitHub](https://github.com/mcsventures/magento2-media-webshell-guard), [product page](https://www.mconnectmedia.com/magento-2-media-webshell-guard.html)
- Admin Login Alert: [GitHub](https://github.com/mcsventures/magento2-admin-login-alert), [product page](https://www.mconnectmedia.com/magento-2-admin-login-alert.html)
- Store Health Check: [GitHub](https://github.com/mcsventures/magento2-store-health-check), [product page](https://www.mconnectmedia.com/magento-2-store-health-check.html)

- Failed Payment Log: [GitHub](https://github.com/mcsventures/magento2-failed-payment-log) | [Product page](https://www.mconnectmedia.com/magento-2-failed-payment-log.html)

- Pending Order Cancel: [GitHub](https://github.com/mcsventures/magento2-pending-order-cancel) | [Product page](https://www.mconnectmedia.com/magento-2-pending-order-cancel.html)

- Email Log: [GitHub](https://github.com/mcsventures/magento2-email-log) | [Product page](https://www.mconnectmedia.com/magento-2-email-log.html)

- CMS Revision History: [GitHub](https://github.com/mcsventures/magento2-cms-revision-history) | [Product page](https://www.mconnectmedia.com/magento-2-cms-revision-history.html)

- Low Stock Digest: [GitHub](https://github.com/mcsventures/magento2-low-stock-digest) | [Product page](https://www.mconnectmedia.com/magento-2-low-stock-digest.html)

- Guest Cart Guard: [GitHub](https://github.com/mcsventures/magento2-guest-cart-guard) | [Product page](https://www.mconnectmedia.com/magento-2-guest-cart-guard.html)

- Admin Action Log: [GitHub](https://github.com/mcsventures/magento2-admin-action-log) | [Product page](https://www.mconnectmedia.com/magento-2-admin-action-log.html)

- Admin Session Manager: [GitHub](https://github.com/mcsventures/magento2-admin-session-manager) | [Product page](https://www.mconnectmedia.com/magento-2-admin-session-manager.html)

All our Magento 2 extensions: [https://www.mconnectmedia.com/magento-2-extensions.html](https://www.mconnectmedia.com/magento-2-extensions.html)

## License

MIT. See [LICENSE](LICENSE).
