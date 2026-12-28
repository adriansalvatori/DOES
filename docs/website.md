# The website (kudosprintmedia.com)

The website sends its quote requests here as **leads**, and shows the products marked "Show on the website" in **Catalogue**. Its side is
documented in its own repository (`docs/does.md`).

## Leads

`POST /api/website/leads` stores a lead by the website's uuid, so receiving it twice is safe. Its files follow one by one
(`POST /api/website/leads/{uuid}/files/01-png`: with a dash, because Hostinger's CDN answers addresses ending in `.png` or `.jpg` itself) and go to the "Website leads" folder in Google Drive; while Drive isn't connected the website keeps
trying. A lead is not an order: someone turns it into a work order from **Leads**, and the lead remembers which one.

## Catalogue

`GET /api/website/catalogue` is everything the website can see. `WebsiteCatalogue` lists each field by hand: costs, prices, markup, suppliers, vendor codes,
variants and internal notes are never in it. Saving a product, category or option tells the website, after the response (`WebsitePing`); the website also checks
every hour. A product needs a category, a photo, a Spanish name and both summaries to be shown.

How people ask for a product isn't written here: a language model on the website reads what customers type.

## Setup

1. `WEBSITE_URL`, and `WEBSITE_SECRET` with the same value as `DOES_SECRET` on the website. Both directions are signed (`RequestSignature`).
2. `php artisan migrate`, then `php artisan catalogue:import-website` once. It completes products that were already here and never touches their
   variants or prices. `--refresh` overwrites later edits.

**`npm run deploy:db` replaces production's database with a local one. Once leads arrive, that erases every lead received since the copy was made.**
