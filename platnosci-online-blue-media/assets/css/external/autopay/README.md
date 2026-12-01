# Vendored Autopay admin stylesheets

These two files are local copies of stylesheets that used to be loaded straight from
`https://plugins-api.autopay.pl/dokumenty/` into the WooCommerce admin:

| Local file     | Upstream source                                          |
|----------------|----------------------------------------------------------|
| `autopay.css`  | `https://plugins-api.autopay.pl/dokumenty/autopay.css`   |
| `vas.css`      | `https://plugins-api.autopay.pl/dokumenty/vas.css`       |

## Why they are vendored (finding F-10)

Loading them remotely meant a compromise of (or a MITM against) that single host could
inject CSS into the authenticated admin page of every shop running this plugin --
enough for UI redressing and, with attribute selectors, limited data exfiltration.
Pulled in 2026-11 during the post-incident security audit; see
`docs/tasks/SECURITY-AUDIT-2026-11/output.md`.

Both files are small (3.5 KB / 1.7 KB) and contain no `url()` or `@import`, so a local
copy is byte-for-byte equivalent in behaviour.

## Refreshing them

They style remote marketing markup (the settings banner and the VAS tab), so if Autopay
changes that markup these copies can drift. The symptom is cosmetic only -- a promo
panel that looks slightly off, never a broken settings page.

To refresh:

```bash
curl -s https://plugins-api.autopay.pl/dokumenty/autopay.css -o assets/css/external/autopay/autopay.css
curl -s https://plugins-api.autopay.pl/dokumenty/vas.css     -o assets/css/external/autopay/vas.css
```

Review the diff before committing -- that review is the point of vendoring.
