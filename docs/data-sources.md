# Data sources and source register

Research date: 2026-10-09. Prepared for the Guam restaurant directory
(`guam-restaurants-core`). This is the project's source register (CLAUDE.md
rule 2): every external source the site uses must have a row in §9.

This is a reading of published terms by a non-lawyer. Terms change; each
claim below links the page it came from and the "last updated" date seen on
that page. Re-check before building an importer.

**How to read the evidence marks**

- ✅ quoted or summarized from the linked official page on 2026-10-09
- ⚠️ from prior knowledge, because the official page could not be read
  from the research environment (blocked by robots.txt or the network);
  verify by hand before relying on it

## 0. Summary

| Source | Recommendation | One-line reason |
|---|---|---|
| OpenStreetMap (Overpass / extracts) | **Use** | Open licence, storable, good base for names, locations, cuisine tags. Attribution and ODbL share-alike apply. |
| US Census TIGER/Line (Guam) | **Use** | Public domain (CC0) village boundaries for village tagging. |
| Guam DPHSS inspection results | **Skip** | Project decision (2026-10-09): the site promotes businesses and will not publish inspection grades or other negative marks. |
| Foursquare Open Source Places | **Use with limits** | Apache 2.0 bulk POI data (name, address, phone, website, category, closed date). Good for gap-filling; quality varies. |
| Guam Phone Book (guamphonebook.com, Guam's yellow pages) | **Skip** | robots.txt disallows automated access (checked 2026-10-19); no published terms allowing reuse. FSQ OS Places is the permitted business-listings source instead (§4c). |
| Foursquare Places API | **Use with limits** (or skip) | Ratings, hours, tips are Premium-only and **cannot be cached** on a server on pay-as-you-go. Little gain over the OS dataset for a directory. |
| Google Places API (New) | **Use with limits** | Attorney cleared the directory-use question (2026-10-10). Store only place IDs (plus the business name an admin saves from the review queue, attorney-cleared 2026-10-20); fetch ratings live; never show Places content on or near a non-Google map. |
| Yelp Places API | **Use with limits** (optional) | Attorney cleared the commercial-use question (2026-10-10). 24-hour cache cap; Yelp ratings may not sit alongside other user-generated content; paid plans start at $229/month. |
| Pika's Best of Guam (PDN) | **Use with limits** | Facts only (year, category, placing) with source URL, pending PDN's reply. See §8 and `docs/awards-research.md`. |
| Instagram and Facebook embeds (the restaurant's own posts) | **Use with limits** | Shown in Instagram's and Facebook's own frames, never copied; posts an editor picked, plus the Facebook page feed. No Meta app or token. See §8a. |
| Mapillary (street-level photos) | **Use with limits** | CC BY-SA 4.0 street photos near the restaurant, shown with the Mapillary logo, the photographer and the licence. Free client token. Counsel to read the terms' commercial-use section (§8a). |
| Openverse (openly licensed photos) | **Removed** (2026-12-03) | Stock cuisine photos looked poor and did not show the restaurant (Sanjay). Removed from the site and the media library. |
| Restaurant websites (photos) | **Use with limits** | Only with the owner's permission, recorded on the restaurant (§8a). Photos on a website belong to whoever took them. |
| Page intro facts (Guampedia, Visit Guam, Guam Daily Post, Wikipedia and others) | **Use** | Facts only, in our own words, with each source listed. See §8c. |
| Village fiesta dates (Guampedia) and weekly food markets (Visit Guam, Stars and Stripes Guam) | **Use** | Facts only (date, village, patron saint; market day, hours, place) with the source link shown beside each one. Truck stops and holiday hours come from owners. See §8d. |
| Buffet days, hours and prices (hotel and restaurant pages, their OpenTable and TableCheck listings) | **Use** | Facts only, with the source link and checked date shown on the listing; owners and editors can update them. See §8f. |
| Japanese and Korean translations (first party, not a data source) | **Use** | Our own interface and page text translated with AI (Claude) during development and shipped with the plugin; no translation service is called. Google, Yelp and Foursquare content is never translated. See §8b. |

**Collection method (2026-10-10).** Data comes through the official APIs
and open datasets above. Small, rate-limited fetches of other public pages
are fine where the site's terms and robots.txt allow it. Google Maps and
Yelp pages are never scraped: both terms ban it outright (Google ToS
§3.2.3(a), Yelp API Terms §5(a)), so the APIs are the only route to their
data (CLAUDE.md rule 1).

## 1. OpenStreetMap via Overpass API

**Fields offered.** Free-form tags. Relevant ones for restaurants:
`amenity` (restaurant, fast_food, cafe, bar, pub, food_court, ice_cream),
`name`, `name:ja`, `name:ko`, `cuisine`, `addr:*`, `opening_hours`,
`phone`, `website`, `diet:*`, `takeaway`, `delivery`, `outdoor_seating`,
`wheelchair`, `brand`, `brand:wikidata`, plus coordinates and, for areas,
geometry (useful for malls: `shop=mall` polygons, so restaurants can be
assigned to a mall by containment). No ratings or reviews.

**Guam coverage.** **Not tested.** The research environment's network
blocks overpass-api.de and every public mirror (HTTP 403 at the proxy), and
overpass-api.de disallows fetch tools in robots.txt. Run these by hand at
<https://overpass-turbo.eu/> before the first import:

```
// Count of eating/drinking places on Guam, by type
[out:json][timeout:90];
area["ISO3166-1"="GU"][admin_level=2]->.gu;
nwr["amenity"~"^(restaurant|fast_food|cafe|bar|pub|food_court|ice_cream)$"](area.gu);
out count;
```

```
// Field completeness sample: export as CSV
[out:csv(::type,::id,amenity,name,cuisine,"addr:street","addr:city",opening_hours,phone,website;true;",")][timeout:90];
area["ISO3166-1"="GU"][admin_level=2]->.gu;
nwr["amenity"~"^(restaurant|fast_food|cafe)$"](area.gu);
out tags;
```

```
// Malls (for mall tagging by polygon containment)
[out:json][timeout:60];
area["ISO3166-1"="GU"][admin_level=2]->.gu;
nwr["shop"="mall"](area.gu);
out tags center;
```

Record the counts and the share of rows with `cuisine`, `opening_hours`,
`phone`, `website` in `docs/progress.md`. Expect Tumon, Tamuning and Hagåtña
to be well mapped and southern villages to be thinner (inferred, not
measured).

**Pricing and limits.** Free. Public instance guidance: under 10,000
queries and 1 GB per day is fine, but ongoing projects should divide by 100
(under 100 queries and 10 MB per day), send an identifying `User-Agent`,
not run queries in parallel, wait 30 s on HTTP 429/406, and use
self-hosted or paid servers for commercial use. ✅
<https://wiki.openstreetmap.org/wiki/Overpass_API> (the page also says the
main instance is currently overloaded). For a weekly Guam import, one query
per run is enough; a Geofabrik extract is an alternative (⚠️ check which
Geofabrik region contains Guam).

**Fallback instance.** When overpass-api.de fails every retry (it often
answers HTTP 504 under load), `import-osm` sends the same single query, with
the same retries and user agent, to <https://overpass.kumi.systems/api/interpreter>,
one of the public instances listed on the Overpass wiki page above. The two
are never queried in parallel, and the fallback is only used after the main
instance has given up. Override it with `GUAM_RESTAURANTS_OVERPASS_FALLBACK_URL`,
or set that to `none` to turn it off.

**Storing, caching, displaying.** Data is under the Open Database Licence
(ODbL 1.0). It may be stored permanently and displayed. Two obligations:

- **Attribution** ✅ <https://osmfoundation.org/wiki/Licence/Attribution_Guidelines>:
  credit "OpenStreetMap" and make clear the data is under the ODbL, for
  example "© OpenStreetMap contributors" linked to
  <https://www.openstreetmap.org/copyright>. On a map, in a corner or
  adjacent to it; for non-map uses, place it where users would look (site
  footer and an "About our data" page).
- **Share-alike.** If we publicly use a *derivative database* (OSM data
  modified or merged with our own facts), that database must be offered
  under the ODbL. A *produced work* (the web pages) only needs attribution.
  Design consequence: keep OSM-derived fields (geometry, OSM tags) in their
  own table keyed by OSM id, separate from first-party content (editorial
  copy, awards, ad data), so only the OSM-derived layer is subject to
  share-alike. ⚠️ Confirm with the OSMF "Collective Database" and
  "Horizontal Layers" community guidelines:
  <https://osmfoundation.org/wiki/Licence/Community_Guidelines>.
- Note Yelp's terms (§3) forbid feeding Yelp geocodes into OSM; never mix
  sources in the OSM layer.

**Recommendation: Use.** Primary seed for restaurant names, locations,
cuisine, mall polygons. Improve gaps by editing OSM directly (good
citizenship, and fixes stay open).

## 2. Google Places API (New)

**Fields offered and SKU tier** ✅
<https://developers.google.com/maps/documentation/places/web-service/place-details>

| Tier | Relevant fields |
|---|---|
| Essentials (IDs only) | `id` (place ID), `photos` (references), `attributions` |
| Essentials | `formattedAddress`, `addressComponents`, `location`, `types`, `plusCode` |
| Pro | `displayName`, `businessStatus`, `googleMapsUri`, `primaryType`, `openingDate` |
| Enterprise | `rating`, `userRatingCount`, `priceLevel`, `priceRange`, `regularOpeningHours`, `nationalPhoneNumber`, `websiteUri` |
| Enterprise + Atmosphere | `reviews` (up to 5 ⚠️), `reviewSummary`, `generativeSummary`, `editorialSummary`, `dineIn`, `takeout`, `delivery`, `servesBreakfast` … `servesVegetarianFood`, `outdoorSeating`, `reservable`, `paymentOptions`, `parkingOptions` |

A request is billed at the highest tier of any field requested.

**Monthly status check** (2026-10-10): `wp guam-restaurants run-job
google-status` asks Place Details for `businessStatus` only (Pro SKU, 5,000
free a month; we stop at 4,500). A `CLOSED_PERMANENTLY` answer counts as one
closed check; nothing from the response is stored except our own count and
date, and the review item keeps only the place ID. `CLOSED_TEMPORARILY`
counts as open.

**Guam coverage.** **Not tested**: no Google API key is available in this
environment. Inferred: Google Maps is the most complete commercial dataset
for Guam, but that cannot be measured without a key.

**Pricing** ✅ <https://developers.google.com/maps/billing-and-pricing/pricing>,
<https://mapsplatform.google.com/pricing/> (free caps are per SKU per month;
the old $200 credit ended 2025-02-28)

| SKU | Free per month | Price per 1,000 after that (to 100k) |
|---|---|---|
| Place Details Essentials | 10,000 | $5 |
| Place Details Pro | 5,000 | $17 |
| Place Details Enterprise (needed for rating, count) | 1,000 | $20 |
| Place Details Enterprise + Atmosphere (needed for reviews) | 1,000 | $25 |
| Text / Nearby Search Pro | 5,000 | $32 |
| Text / Nearby Search Enterprise | 1,000 | $35 |
| Text Search Enterprise + Atmosphere | 1,000 | $40 |

Because ratings cannot be cached (below), every page view that shows a
Google rating is a billable Enterprise call: 1,000 free views a month, then
$20 per 1,000.

**Storing and caching** ✅ Maps Service Specific Terms §A.3 and §B.14
(last modified 2026-06-10)
<https://cloud.google.com/maps-platform/terms/maps-service-terms>; Maps
Platform ToS §3.2.3 (last modified 2026-08-26)
<https://cloud.google.com/maps-platform/terms>

- Place ID: may be stored indefinitely.
- Latitude/longitude: may be cached up to 30 consecutive days, then deleted.
- Everything else (names, addresses, ratings, counts, hours, reviews): no
  caching. §3.2.3(a) bars pre-fetching, storing or rehosting, and
  specifically "copy and save business names, addresses, or user reviews".
- §3.2.3(c)(iv) bars using Places lat/lng for point-in-polygon analysis, so
  Google coordinates **cannot** be used to assign restaurants to villages
  or malls.

**Display rules** ✅
<https://developers.google.com/maps/documentation/places/web-service/policies>
(updated 2026-10-07)

- Without a Google map: show the Google Maps logo (16–19 dp tall; outlined
  on busy backgrounds), or the text "Google Maps" when space is tight;
  never hide or alter it.
- Show any third-party attributions returned, as "Google Maps" plus the
  provider name.
- Reviews and photos: credit the author (name, avatar, profile link when
  space allows; avatar at minimum); give each a link to the source on
  Google Maps (`googleMapsUri`) and a report link (`flagContentUri`); show a
  notice describing how reviews are ordered and filtered (default:
  relevance).
- Review summaries: heading "Review summary", the API's `disclosureText`
  unmodified directly below, and the provided links.
- Places content must not appear on or near a non-Google map (ToS
  §3.2.3(e), Service Terms §14.2).

**Blocking issue.** ToS §3.2.3(d)(iii): the customer will not "use the
Google Maps Core Services in a listings or directory service or to create
or augment an advertising product." Places API (New) is listed as a Core
Service ✅ <https://cloud.google.com/maps-platform/terms/maps-services>.
An ad-supported restaurant directory fits that description on a plain
reading.

**Attorney review (2026-10-10).** Sanjay's Guam attorney advised that
the terms are fine for this use, which covers the §3.2.3(d)(iii) concern
above. Keep a note of that advice with the project's legal records.

**Recommendation: Use with limits.** Use Places for live ratings, review
counts and (optionally) reviews on listing pages, within these rules:

- Store only the place ID. Match restaurants to place IDs once, then fetch
  `rating` and `userRatingCount` live per page view (Enterprise SKU).
- Never use Google coordinates for village or mall tagging (use OSM).
- On any page that shows Google content, the map must be a Google map. Use
  the **Maps Embed API** there: it is "free to use with unlimited requests"
  ✅ <https://developers.google.com/maps/documentation/embed/usage-and-billing>.
  Browse and map pages that use OSM-based tiles (§6a) show no Google content.
- Show the Google Maps attribution and the review rules listed above.
- Budget: 1,000 free Enterprise calls a month, then $20 per 1,000 views.
- Discovery (`wp guam-restaurants discover`, 2026-10-10): Text Search
  "restaurants in <village or mall>, Guam" restricted to Guam's box, with
  field mask `places.id,places.displayName,places.businessStatus` (Text
  Search Pro: 5,000 free a month; one full run is at most 75 requests).
  Only the place ID is stored, in the review queue; names are compared in
  memory to skip places we already list and are not kept.
  Since 2026-10-13 discovery works through a search log (docs/scheduling.md)
  that also searches place types per village and cuisines; the log stores
  our query text and result counts only, nothing Google returns. A daily
  job runs the never-run searches first and re-checks each search weekly
  (about 140 searches and up to 3 requests each, so roughly 1,800 to 2,000
  requests a month), stopping at the free allowance under the $0 cap.
  "Add as restaurant" in the review queue creates a draft holding the place
  ID; the name and details are entered by hand.
  Since 2026-10-19 the review queue can show each discovered place's
  current name, address and business status on request ("Show Google names
  on this page"): Place Details with field mask
  `displayName,formattedAddress,businessStatus` (Pro: 5,000 free a month,
  we stop at 4,500 under the $0 monthly cap), one call per place per page
  view, displayed with "Google Maps" attribution. Since 2026-10-20 the name
  also fills the place's name box, and saving the page keeps it as the
  draft restaurant's title: Sanjay's Guam attorney advised that a business
  name is public knowledge and cleared storing it (Sanjay, 2026-10-20).
  This is the one exception to "store only the place ID"; the address,
  status and every other Google field are still not stored. Places Google
  lists as permanently closed are left blank and pre-ticked to skip.
- Matching (`wp guam-restaurants match-ratings --source=google`,
  2026-10-10): Text Search with the restaurant's name, biased to 150 m
  around its OSM coordinates, field mask
  `places.id,places.displayName,places.location` (Text Search Pro). Google
  names and coordinates are compared in memory for a confidence score and
  dropped; only the place ID and our score are stored. Google coordinates
  are not used for any point-in-polygon tagging.

## 3. Yelp Places API (formerly Fusion)

**Fields offered.** Business search and details: name, categories, rating
(stars), review count, price, phone, address, coordinates, hours,
photos, transactions, attributes. Review excerpts: up to 3 per business on
Enhanced, up to 7 on Premium, first 160 characters each; Base has no photos
or excerpts. ✅ <https://business.yelp.com/data/products/places-api/>
(the FAQ there uses older plan names; tier contents may have moved).

**Guam coverage.** **Not tested**: no Yelp key, and api.yelp.com is blocked
from this environment. Inferred: Yelp covers Guam, but sparsely compared
with the US mainland.

**Pricing** ✅ <https://business.yelp.com/data/products/places-api/>

| Plan | Monthly | Overage per 1,000 | Includes |
|---|---|---|---|
| Base | $229 | $5.91 | Base attributes, no photos, no excerpts |
| Enhanced | $299 | $6.57 | Up to 3 photos and 3 excerpts |
| Premium | $643 | $14.13 | Up to 12 photos, 7 excerpts, Review Highlights |

Free: 30-day trial with 5,000 calls (business email required). Minimum
1,000 calls billed per day. Over 150,000 calls a month needs a sales
contract. No ongoing free tier.

**Storing and caching** ✅ Yelp API Terms (last updated 2026-09-22)
<https://terms.yelp.com/developers/api_terms/>

- §5(a): no storing any Yelp Content longer than 24 hours, except Yelp
  business IDs, which may be kept "solely for back-end matching purposes".
- §5(b): may not modify Yelp Content "or use it to update or create your
  own database of business listing information".
- §4 and §7.5: on termination, delete everything and certify it on request.

**Other restrictions that matter here** ✅ same page

- §5(c): may not display Yelp ratings "alongside or in conjunction with
  other user-generated content", or use them to benefit a Yelp competitor.
  This conflicts with showing Google ratings or our own visitor highlights
  on the same page.
- §5(d): no use "for any commercial purpose without the express written
  consent of Yelp". §1/§5 define non-commercial as use that generates no
  promotional or monetary value. A site selling restaurant ads is
  commercial. Whether a paid plan counts as that consent is not stated;
  get it in writing.
- §5(e), (l), (q): keep Yelp's hyperlinks and tracking parameters intact;
  no URL shorteners.
- §5(g): Yelp geocodes must not be used in OpenStreetMap or contributed to
  open-source maps.
- §5(j): may not let users rate, vote or comment on Yelp Content.

**Display rules (stars and logos).** ⚠️ The Display Requirements page
(<https://docs.developer.yelp.com/docs/display-requirements>) and brand
page (<https://www.yelp.com/brand>) disallow automated fetching, so they
were not read. From prior knowledge, verify by hand: use Yelp's official
star-rating image assets (never redraw stars or show a bare number); show
the Yelp logo or burst next to Yelp content; show the review count with
the stars; link the business name, stars, and review count back to the
Yelp business page using the URL the API returns; attribute every excerpt
to Yelp and its author; follow Yelp's logo size, clear-space, and colour
rules.

**Attorney review (2026-10-10).** Sanjay's Guam attorney advised that
the terms are fine for this use, which covers the §5(d) commercial-use
concern above.

**Recommendation: Use with limits (optional).** Worth adding only if
Google ratings leave gaps, because it costs at least $229/month. If used:
store only Yelp business IDs; cache other fields for no more than 24 hours;
keep Yelp ratings on a page section with no other ratings or visitor
content; use Yelp's star images, logo and links as returned. Read the
display requirements by hand from a browser before launch.

## 4. Foursquare

### 4a. Foursquare Places API

**Fields offered** ✅
<https://docs.foursquare.com/fsq-developers-places/reference/response-fields>

- Pro: name, location, categories, `tel`, `website`, `social_media`,
  `date_closed`.
- Premium: `rating` (0–10), `stats` (counts of ratings, tips, photos),
  `popularity`, `price` (1–4), `hours`, `menu` (URL), `tips` (text),
  `photos`, `tastes`, `attributes`.

**Guam coverage.** **Not tested**: no key, and the API host is blocked from
this environment.

**Pricing** ✅ <https://foursquare.com/pricing/>: Pro endpoints free for
the first 500 calls a month (the page also advertises 10,000 free Pro calls
in the sandbox; the two figures are not reconciled), then $15 per 1,000.
Premium (any Premium field, tips, photos) from $18.75 per 1,000 with no
free tier.

**Storing and caching** ✅ Usage Guidelines
<https://developer.foursquare.com/docs/usage-guidelines>: Foursquare place
IDs, photo IDs and address IDs may be cached without time limit. Other
attributes: pay-as-you-go and sandbox customers may not cache at all;
enterprise customers may cache for 24 hours on the end user's device only,
"no server-based caching is permitted".

**Attribution and other terms** ✅ API License Agreement (last updated
2024-02-29) <https://foursquare.com/legal/terms/apilicenseagreement/>:
"Powered by Foursquare" branded attribution on every page or screen that
shows the data; no derivative works; no use for other purposes without
written consent; calculated scores and reliability metrics are internal
use only (§2.3); no using the data to market to the listed businesses
(§2.5.4), which matters for ad sales.

**Recommendation: Use with limits.** Only if live per-view Foursquare
ratings or tips are wanted, with "Powered by Foursquare". Otherwise use the
open dataset below.

### 4b. Foursquare Open Source Places (FSQ OS Places)

✅ <https://docs.foursquare.com/data-products/docs/fsq-places-open-source>,
schema <https://docs.foursquare.com/data-products/docs/places-os-data-schema>

- Licence: Apache 2.0. Storable and modifiable; keep the licence and
  copyright notice (put it on the "About our data" page).
- Fields: `fsq_place_id`, name, latitude/longitude, address, locality,
  region, postcode, country, `tel`, `website`, `email`, Facebook /
  Instagram / X ids, category ids and labels, `date_created`,
  `date_refreshed`, `date_closed`, `unresolved_flags`. Delta files give
  add/update/remove/merge per release. No ratings, hours, or tips.
- Guam coverage: **not tested** (download hosts blocked here). Filter on
  `country = 'GU'` after download.
- Use: cross-check OSM, find restaurants OSM lacks, flag closures via
  `date_closed`. Treat `date_refreshed` as a staleness signal and verify
  before publishing.
- Access (checked 2026-10-19): the dataset is now gated on Hugging Face
  (<https://huggingface.co/datasets/foursquare/fsq-os-places>): sign in,
  accept the conditions once, and use an access token. The public S3 bucket
  now holds only LICENSE.txt and NOTICE.txt. Files are under
  `release/dt=YYYY-MM-DD/places/parquet/`. Hugging Face is blocked from the
  cloud research environment, so Guam coverage is still untested.
- In use since 2026-10-19: `make fsq-extract` (bin/fsq-extract-guam.py,
  DuckDB) writes Guam's rows to `.cache/fsq-guam.jsonl`, and
  `wp guam-restaurants import-fsq` imports them (docs/run-fsq-import.md).
- Since 2026-11-27 the monthly link sweep (§8h) also reads the same file:
  a restaurant linked to a row with `date_closed` or a `closed` /
  `doesnt_exist` flag gets a closure item in the review queue. Nothing new
  is downloaded or stored.

## 4c. Guam yellow pages (Guam Phone Book)

Requested 2026-10-19 as a source of restaurants to look up.

- <https://www.guamphonebook.com/> (Guam's printed and online yellow pages,
  with a mobile app at mobapp.guamphonebook.com): robots.txt disallows
  automated fetching for both hosts (the fetch tool refused with
  ROBOTS_DISALLOWED on 2026-10-19), and the hosts are also blocked from the
  research environment and the user's device link. No terms of use granting
  reuse of the listings were found. **Not used** (CLAUDE.md rule 1).
- The Guam Guide (theguamguide.com) states "All text, images, and content
  on this website are protected by U.S. and International copyright laws"
  and lists businesses only as editorial content: research reference only (§10).
- Guam DRT does not publish a list of licensed businesses (its website
  directory PDF lists only its own offices).
- Closest permitted alternative: FSQ OS Places (§4b), which carries the same
  phone-book fields (name, address, phone, website, email, Facebook and
  Instagram IDs, category) under Apache 2.0.
- If wanted, ask the Guam Phone Book's publisher for a licensed data feed;
  it would need written permission before any import.

## 5. Guam DPHSS food-establishment data

**Recommendation: Skip (project decision, 2026-10-09).** The directory is a
tourist-friendly site that promotes businesses, so it will not show
inspection grades, demerits, or closures.

For the record, DPHSS's Division of Environmental Health publishes "DEH
Sanitation Inspection Results" PDFs (grade, demerits, inspection date and
type per establishment) linked from
<https://www.dphss.guam.gov/reports-resources>, and publishes no list of
permitted establishments (<https://dphss.guam.gov/sanitary-permits>). No
DPHSS data is imported.

## 6. US Census TIGER/Line for Guam villages

✅ <https://catalog.data.gov/dataset/tiger-line-shapefile-2024-state-guam-gu-county-subdivision>

- Dataset: TIGER/Line 2024 County Subdivisions, Guam (state FIPS 66).
  Download: <https://www2.census.gov/geo/tiger/TIGER2024/COUSUB/tl_2024_66_cousub.zip>
  (check for a 2025 edition under `TIGER2025/` first).
- Fields (standard TIGER county-subdivision layout ⚠️ confirm in the file):
  `STATEFP`, `COUNTYFP`, `COUSUBFP`, `GEOID`, `NAME`, `NAMELSAD`, `ALAND`,
  `AWATER`, internal point lat/lon, polygon geometry.
- Coverage ✅ **confirmed 2026-10-10** via the TIGERweb REST service
  (layer 22, `STATE='66'`): 19 villages ("municipality") plus one
  "County subdivision not defined" feature (GEOID 6601000000, water/unassigned,
  ignore it). Census uses Chamorro spellings, so store an alias for the
  common English name:

  | Census NAME | Common alias | GEOID |
  |---|---|---|
  | Agana Heights | | 6601004650 |
  | Asan | Asan-Maina | 6601013100 |
  | Barrigada | | 6601017650 |
  | Chalan Pago-Ordot | | 6601026100 |
  | Dededo | | 6601028050 |
  | Hagåtña | Hagatna, Agana | 6601034800 |
  | Hågat | Agat | 6601034653 |
  | Humåtak | Umatac | 6601035528 |
  | Inalåhan | Inarajan | 6601035503 |
  | Malesso' | Merizo | 6601044403 |
  | Mangilao | | 6601046250 |
  | Mongmong-Toto-Maite | | 6601051450 |
  | Piti | | 6601059250 |
  | Sånta Rita-Sumai | Santa Rita | 6601062828 |
  | Sinajana | | 6601065750 |
  | Talo'fo'fo | Talofofo | 6601069650 |
  | Tamuning | Tamuning-Tumon-Harmon | 6601071600 |
  | Yigo | | 6601083300 |
  | Yona | | 6601084600 |

  Bounding box roughly 144.56–145.01°E, 13.18–13.71°N.
- Licence: CC0 1.0 per data.gov. Store permanently. Attribution not
  required; credit "US Census Bureau TIGER/Line" anyway. Free, no limits.
- Use: point-in-polygon on **OSM** (not Google) coordinates to tag each
  restaurant's village. Overlay names for informal areas (Tumon, Upper
  Tumon, Harmon) as our own "area" tags inside the official village.

**Recommendation: Use.**

## 6a. Map tiles

**Built 2026-10-10: MapLibre GL JS 6.13.0 (self-hosted, BSD-3-Clause; updated
from 5.24.0 for CVE-2026-85061, docs/security.md §6), with
the vector style URL set by `GUAM_RESTAURANTS_MAP_STYLE_URL`.** Switching
providers is a configuration change, not a code change.

**Decision (Sanjay, 2026-10-10): launch on OpenFreeMap.** If it has outages, switch to MapTiler Flex by setting the style URL.

**Default when the setting is empty: OpenFreeMap** (Positron style,
`https://tiles.openfreemap.org/styles/positron`). Read 2026-10-10 at
<https://openfreemap.org/> and <https://openfreemap.org/tos/>:
- "Using our public instance is completely free." No registration, no API
  keys, no cookies.
- Commercial use: "Yes."
- "There are no limits on the number of map views or requests."
- "I don't offer SLA guarantees." The terms say the service is "as-is" and
  "may [be] discontinue[d] at any time without notice". Requests go through
  Cloudflare. Hungarian law governs.
- Attribution is required. MapLibre shows it automatically
  ("OpenFreeMap © OpenMapTiles Data from OpenStreetMap").
- Prohibited: collecting data from the service in automated ways. We only
  display tiles in visitors' browsers.

So no paid tile plan is needed to launch. The risk is availability, since
there is no SLA.

**Paid option with an SLA, chosen earlier for stability: MapTiler Cloud
Flex.** Sanjay had asked for the most stable, most recommended option, and
MapTiler was picked on that basis. To use it, set
`GUAM_RESTAURANTS_MAP_STYLE_URL` to a MapTiler style URL that includes the
key.

| | |
|---|---|
| Plan | Flex, $30/month: 25k map sessions and 500k API requests ✅ <https://www.maptiler.com/cloud/pricing/> |
| Overage | $2.50 per 1k sessions, $0.15 per 1k API requests; set a spending limit |
| Free plan | Testing and non-commercial use only, so use it for development, not production |
| Attribution | MapTiler logo optional on Flex; **OSM attribution is always required** (ODbL, §1), e.g. "© MapTiler © OpenStreetMap contributors" |
| Key handling | The key is part of the style URL in the environment variable, restricted to the site's domains (CLAUDE.md rule 8) |

**Fallback: Stadia Maps Starter**, $20/month for 1M credits (1 credit per
basemap tile); commercial use is allowed on paid plans only ✅
<https://stadiamaps.com/pricing/>. Keep the tile URL and attribution
configurable so switching is a settings change.

**Not for production: tile.openstreetmap.org.** The OSMF policy says
availability is "best-effort" with "no SLA or guarantee", and heavy users
may be blocked without notice ✅
<https://operations.osmfoundation.org/policies/tiles/>.

**Google rule.** Pages showing Google ratings use the Google Maps Embed
API for their map instead (§2), with `GUAM_RESTAURANTS_GOOGLE_MAPS_EMBED_KEY`.
Without that key they show no map, only a directions link. OSM-based maps
and Google content therefore never share a page (`Site\Maps::restaurant_map_kind()`).

## 7. Answers to the five questions

**(1) How long may star ratings and review counts be cached?**

| Source | Ratings and counts |
|---|---|
| Google | Not at all. Only the place ID may be stored (indefinitely) and lat/lng for 30 days. Fetch rating and `userRatingCount` live. |
| Yelp | Up to 24 hours, then delete. Only business IDs may be kept longer. |
| Foursquare API | Pay-as-you-go: not at all. Enterprise: 24 hours on the user's device only, never on our server. |
| OSM, TIGER, FSQ OS | No ratings offered. |

**(2) May review text be displayed, how much, and with what attribution?**

- Google: yes, as returned (up to 5 reviews ⚠️), unmodified and unfiltered
  (also CLAUDE.md rule 4). Credit the author (avatar at minimum; name and
  profile link when space allows), show the Google Maps logo or text,
  link each review to Google Maps and provide the report link, and show a
  notice explaining ordering. Summaries need the "Review summary" heading
  and Google's disclosure text. The directory-use question in §2 was cleared by the attorney.
- Yelp: only the excerpts the API returns (up to 3 or 7 per business,
  160 characters each, depending on plan), unmodified, with Yelp's
  hyperlink intact, Yelp branding, and author attribution; not next to
  other UGC; commercial use cleared by the attorney (§3).
- Foursquare: tips are a Premium field; show as returned with "Powered by
  Foursquare"; no server caching.

**(3) May rating history be stored?**
No for every commercial source: Google forbids caching ratings, Yelp caps
storage at 24 hours, Foursquare forbids server caching. A "rating over
time" chart can only use first-party data (our own visitor highlights or
editorial scores). Change tracking on facts (open/closed, address, hours
from OSM and owner submissions, awards) is fine.

**(4) What display rules apply to Yelp stars and logos?**
⚠️ Not verified (Yelp's display-requirements and brand pages block
automated reading). From prior knowledge: official Yelp star images only,
Yelp logo or burst beside the content, review count shown with the stars,
link back to the Yelp business page with the API-supplied URL, follow
Yelp's size and clear-space rules. Verified from the API Terms: no implied
endorsement by Yelp (§5(h)), no suggestion Yelp is the author of our
content (§5(o)), keep Yelp links and tracking parameters (§5(e), (l)), and
no Yelp ratings alongside other user-generated content (§5(c)).

**(5) What do Google's terms require when ratings are shown outside a
Google map?**
Showing Places content with no map is allowed (Service Terms §14.1), but
it must never appear with or near a non-Google map (§14.2, ToS §3.2.3(e)),
so a page with our OSM map cannot also show Google ratings. Show the
Google Maps logo (or "Google Maps" text if space is tight) unaltered, any
third-party attributions, author credit for reviews, links to Google Maps
and to report content, and an ordering notice. Ratings are fetched live,
not stored. Separately, ToS §3.2.3(d)(iii) bars using Core Services in a
listings or directory service, which the attorney has cleared for this use (§2).

## 8. Pika's Best of Guam (Pacific Daily News)

Sources and research in `docs/awards-research.md` (§5, §7).

| Source | URL | Use |
|---|---|---|
| 2023 winners PDF | <https://guampdn.biz/pikasbestofguam/2023-Winners.pdf> | Facts: year, category, placing |
| 2023 voting page | <https://www.guampdn.biz/advertising/pikabestofguam/> | Schedule facts |
| PDN main site, Internet Archive | guampdn.com, web.archive.org (blocked here; check by hand) | Earlier years |

**Recommendation: Use with limits.** Record facts only (award name, year,
category, placing) with a source URL per fact; no copied text, images or
logo. Hold off importing full winner lists until PDN answers the
permission email in `docs/awards-research.md` §8.

## 8a. Photos (added 2026-10-20, changed 2026-12-04)

Sanjay asked for card photos from restaurant websites, else from an image
search. Website and image-search photos are copyrighted by whoever took
them, and `docs/legal-and-policy.md` promises to remove photos the site
uploaded without a license, so neither is copied without permission.

2026-12-03: Sanjay found the stock cuisine photos ugly and wanted actual
restaurant images, free only (no Google Places photos). His order: (1) the
restaurant's own Instagram and Facebook posts, embedded; (2) a Mapillary
street photo when there is no other image. The stock photos are removed.

| | |
|---|---|
| Order | Featured image (set by an editor), then the verified owner's photos (claimed listings), then the newest approved visitor upload. Without one: on the restaurant page top, the first Instagram or Facebook post an editor picked; then a street photo from Mapillary; then a plain panel with an icon and the cuisine name (`Site\Restaurant_View::media()`). List cards and maps never load embeds, so they go from the restaurant's own photo to the street photo. |
| Our own photos | Restaurants > Photo run (`Photos\Photo_Run`, editors and administrators): a phone page listing the published restaurants with no photo of their own, nearest first (the phone's location, asked only on that screen). A photo taken there becomes the featured image at once: a copy at most 2048 px, JPEG, with camera and location data removed; the original is not kept. We took these photos, so they need no permission note or credit. Added 2026-12-04, when Mapillary had a street photo for only 6 of 240 places. |
| Owner photos on request | Restaurants > Photo requests (`Photos\Photo_Requests`): the restaurants with no photo of their own, with their Facebook, Instagram, website, phone and email links and a ready message asking for 2 or 3 photos, or for a yes to use their website or Instagram photos. Editors copy the message into the owner's channel and keep a status (To ask, Asked, Said yes, Said no) and a note. A photo an owner sends is added there with "who said yes, how and when", kept on the image as `_gr_photo_permission` like a website photo, and becomes the featured image. A yes to website or Instagram photos goes through the "Photo from the restaurant's website" box. Added 2026-12-04. |
| Website photo | Restaurant edit screen, box "Photo from the restaurant's website": image address, who gave permission, how and when, and a tick box. Without the note and tick nothing is downloaded. The note is kept on the image (`_gr_photo_permission`). |
| Instagram and Facebook posts | Restaurant edit screen, box "Instagram, Facebook and street photos": the Instagram profile and Facebook page links (from Foursquare, or set there) and up to 3 post links (`gr_social_posts`). Shown with Instagram's embed frame (`instagram.com/p/<code>/embed/`) and Facebook's Embedded Posts and Page Plugin frames (`facebook.com/plugins/post.php`, `page.php`). The photos stay on the restaurant's account; nothing is copied or stored but the links. The Meta oEmbed API is not used: since 2025-11-03 it needs business verification and App Review (developers.facebook.com, "Meta oEmbed Read"). Facebook ended only its Like and Comment plugins on 2026-02-10; Page Plugin and Embedded Posts continue. |
| Facebook page feed | When a listing has a Facebook page link, the Photos section shows the page's latest posts (Page Plugin), unless an editor ticks "Do not show the Facebook page feed". Nobody checked that the link is right, so it never takes the top of the page. |
| Loading | The frames load from the visitor's browser after the page has loaded, when they come near the screen (`assets/site/social.js`). Instagram and Facebook receive the visitor's IP address and may set cookies in their frames (privacy policy, "Content from other services"). The CSP allows `https://www.instagram.com` and `https://www.facebook.com` in `frame-src`. |
| Street photo | Mapillary API, <https://graph.mapillary.com/images>, with a free client token (`GUAM_RESTAURANTS_MAPILLARY_TOKEN`, from <https://www.mapillary.com/dashboard/developers>; sent in the `Authorization: OAuth` header). `wp guam-restaurants street-photos` searches a box 60 m around each restaurant that has no photo of its own (Mapillary's box limit is 0.01 square degrees), keeps flat photos (no 360°) whose camera points within 45° of the restaurant, and downloads the best one (near, facing it, recent) from `thumb_2048_url` into the media library. Thumbnail addresses expire, so the copy is kept. |
| Street photo credit | Mapillary's terms (§11, effective 2024-02-15): sites that serve downloaded images must show the Mapillary logo and link to Mapillary or the image page. Each street photo shows "Street photo", the Mapillary logo linked to `mapillary.com/app/?pKey=<id>`, the photographer's user name and CC BY-SA 4.0 linked to the deed. The logo (white, `assets/site/mapillary-logo.svg`) comes from the MIT-licensed mapillary-js 4.1.2 package. ⚠️ Mapillary's terms §12 limit commercial use of the Mapillary Services; the images themselves are CC BY-SA. Counsel to confirm before launch. |
| Rate limits | Mapillary search: 10,000 requests a minute per app. The command waits 1 second between restaurants and retries with backoff; a refused token stops the run. graph.mapillary.com is blocked from the cloud environment, so the command runs on Sanjay's machine or the server. ⚠️ unverified from here |
| Review | Look at a few pages after a run. Remove a street photo that does not show the place on the restaurant edit screen (tick "Remove this street photo") or with `--restaurant=<id> --remove`; that photo is not picked again (`_gr_street_rejected`). |
| Stock photos (removed) | Until 2026-12-03 each cuisine had an illustrative Openverse photo (`cuisine-photos`). Sanjay found them ugly and asked for real restaurant images. The migration `2026-12-03-remove-stock-photos` deletes those images and their files. |

## 8b. Japanese and Korean translations (added 2026-10-20)

Not a data source: translations of text we already publish, written with Claude during
development (`docs/translation.md`). Google Cloud Translation through TranslatePress was
considered first and dropped (cost, attribution rules); nothing is sent to a translation
service.

| | |
|---|---|
| What is translated | Our own interface text (`languages/*.po`), page titles and text blocks, theme headings and labels, cuisine names and price levels, and the shipped page intros (§8c) (`data/translations/*.php`). |
| Not translated | Restaurant names, addresses, village and mall names, reviewer and author names, photo credits, restaurant descriptions, owner text, visitor reviews, and all Google, Yelp and Foursquare content. Legal, editorial policy and advertiser pages stay English. |
| Label | Every translated page says it is an AI translation and links the English original and the Translations section of the Data sources page, which says the English page applies. |
| Google Places in other languages | Place Details accepts `languageCode`; Google then returns its own text (hours, review dates, its own review translations) in that language. Used on translated pages; still shown as returned and never stored. <https://developers.google.com/maps/documentation/places/web-service/place-details> |

## 8c. Page intros (added 2026-10-26)

Short intros at the top of every seeded village, mall and cuisine page and
every Guam favorite dish page (55 in all), shipped in
`data/intros.php` with Japanese and Korean versions in
`data/translations/*.php`. Sanjay approved the English text on 2026-10-26.
The text is our own words (CLAUDE.md rule 3); the facts in it (history,
landmarks, events, how a dish is made) come from the pages below, which
were read by hand, not fetched by an import. Intros name no restaurants and
give no counts. A one-time migration (`2026-10-26-page-intros`) copies them
into term Descriptions that are still empty; a Description written in
wp-admin is never replaced. Owner input: the restaurants at Pacific Place
(Outback, Capricciosa, Primo Pizzakaya) and the rename of The Plaza to
Dusit Place came from Sanjay.

| Source | URL |
|---|---|
| Guampedia (village and food pages, 29 pages) | <https://www.guampedia.com/>; every page is listed in §11 |
| Wikipedia | <https://en.wikipedia.org/wiki/Agana_Shopping_Center> |
| Wikipedia | <https://en.wikipedia.org/wiki/Demographics_of_Guam> |
| Wikipedia | <https://en.wikipedia.org/wiki/Guam_Premier_Outlets> |
| Wikipedia | <https://en.wikipedia.org/wiki/Micronesia_Mall> |
| Wikipedia | <https://en.wikipedia.org/wiki/Tinaktak> |
| Wikipedia | <https://en.wikipedia.org/wiki/Villages_of_Guam> |
| Stars and Stripes Guam | <https://guam.stripes.com/food-drink/taste-of-guam-hafaloha-shaved-ice-mixes-chamorro,-hawaiian-cultures.html> |
| The Guam Guide | <https://theguamguide.com/shopping/the-plaza> |
| Annie's Chamorro Kitchen | <https://www.annieschamorrokitchen.com/apigigi/> |
| Guam Daily Post | <https://www.postguam.com/news/local/dusit-now-manages-second-guam-hotel-shopping-center/article_298c20ee-a4a0-11ea-8a9a-afa55b5c8f40.html> |
| Guam Daily Post | <https://www.postguam.com/news/local/gvb-reports-year-end-tourism-surge/article_91271d71-e3ce-4128-be59-9929cbee7e00.html> |
| Guam Daily Post | <https://www.postguam.com/news/local/tourism-market-shift-prompts-mall-to-adjust/article_80a9abea-d66f-11e8-888d-3f5379ffd4be.html> |
| Visit Guam (Guam Visitors Bureau) | <https://www.visitguam.com/listing/chamorro-village/3734/> |
| Visit Guam (Guam Visitors Bureau) | <https://www.visitguam.com/listing/dusit-place/1043/> |

## 8d. Fiestas, markets, truck stops and holiday hours (added 2026-10-27)

The This week on Guam page (`/this-week/`), the fiesta line on village
pages and the open-now checks use four kinds of facts. All are entered by
hand or by owners; nothing here is imported or scraped.

| | |
|---|---|
| Village fiestas | `data/fiestas.php`: 40 dates for 2026 (date, village, the community the calendar names, patron saint), read by hand on 2026-10-27 from Guampedia's fiesta calendar. Calendar communities map to our villages (Tumon to Tamuning, Maina and Asan to Asan-Maina, Malojloj to Inarajan, Sumai to Santa Rita and so on). Church-wide feasts with no village fiesta are left out. The Church sets the dates each year, so the page says to check with the parish. Add the 2027 dates when the calendar is updated. |
| Weekly food markets | `data/markets.php`: four markets (day, hours, place) from the pages below, each shown with its source and the date it was checked (2026-10-27). Hours a source does not give are shown as "hours not published". |
| Editing | Restaurants > Markets and fiestas (administrators). Every row needs a seeded village and a source link; a save replaces the shipped lists, and "Use the shipped lists instead" goes back. |
| Food truck and pop-up stops | Owner input: verified owners (dashboard) and editors (restaurant screen) list dated stops, repeating weekly for up to 8 weeks, at most 30 and 60 days ahead. Shown as "Stops listed by the owner". |
| Holiday and special hours | Owner input: closed all day, or other hours, for up to 20 dates within a year. These replace the weekly hours that start that day for Open now, Open late, Open at and the open-now label. Shown as "Set by the owner or our editors". |

| Source | URL | Use |
|---|---|---|
| Guampedia fiesta calendar | <https://www.guampedia.com/guam-fiesta-calendar> | 2026 fiesta dates |
| Visit Guam (Guam Visitors Bureau) event page | <https://www.visitguam.com/event/chamorro-village:-wednesday-night-market/518361/> | Chamorro Village Wednesday Night Market day and hours |
| Stars and Stripes Guam | <https://guam.stripes.com/food-drink/'buy-local'-at-guam's-agat-tuesday-night-market.html> | Hågat Tuesday Night Market day and place |
| Stars and Stripes Guam | <https://guam.stripes.com/travel/guam-marketplaces-full-of-life-energy-fun.html> | Mangilao Night Market and Dededo Flea Market days, hours and places |
| Guam Daily Post | <https://www.postguam.com/news/local/food-trucks-lose-frequented-spots-at-skinner-plaza/image_251e21c8-79c0-11ec-ba48-17ee25a73e97.html> | Checked, not used: a 2022 story on food trucks leaving Skinner Plaza, with no current schedule. Truck stops come from owners instead. |

## 8e. Hotels for "Restaurants near" pages (added 2026-11-27)

The `/restaurants-near/` pages (English audience idea E6, comparison
addition 21) need hotel names and locations. They come from OpenStreetMap,
the same source as §1, under the same ODbL terms: the pages credit
"© OpenStreetMap contributors" with a link to the copyright page.

| | |
|---|---|
| What is read | `tourism=hotel` with a `name` inside Guam's bounding box: name (`name:en` first), OSM id, and the point (nodes) or center (ways and relations). Nothing else is stored. |
| How | `wp guam-restaurants hotels import` (or the button on Restaurants > Hotels): one Overpass request with the §1 usage rules (identifying user agent, retries, fallback instance). `--input=<file>` reads a saved response. Idempotent; counts go to Import runs as source `osm-hotels`. |
| Stored | Option `guam_restaurants_hotels`: name, OSM id, lat/lng, village (Census polygons, §6), hidden flag, source link. Hotels gone from OSM are removed on the next import; hidden ones stay hidden. |
| Added by hand | An administrator can add a hotel OSM lacks, with latitude, longitude and the source link for them. Better: add it to OSM and import again. |
| Not tested here | Overpass is blocked from the cloud container, so the hotel query has only run against test data. The first real run is on the local or live site. |
| Not used | Hotel lists on tourism and booking sites. |

## 8f. Buffets and all-you-can-eat (added 2026-11-26)

English audience idea E22. Each place's buffet facts (kind, meals, days,
times, adult price per person, a short note) are stored in `gr_buffet` and
shown on the listing with their source and the date they were checked.
Owners and editors can change them; nothing is imported or scraped.

| | |
|---|---|
| First list | `data/buffets.php`: 14 places read by hand on 2026-11-26 and 27, 10 with prices. Each row keeps the page it came from; prices are copied as facts, the notes are our own words. Applied by migration `2026-11-26-buffet-research` and `wp guam-restaurants buffets apply`, matched by name within the village; facts an owner or editor set are never replaced. |
| Owner input | Verified owners set the same fields from their dashboard. Shown as "From the owner, updated (date)". |
| Editor input | The restaurant screen's "Buffet or all-you-can-eat" box, with a source address shown on the listing. |
| Not used | Review-site prices (Wanderlog, Tripadvisor reviews), undated agency lists, expired promotions. Korean BBQ all-you-can-eat places could not be confirmed from a page the restaurant publishes (their pages are on Facebook, which blocks automated reading), so none ship; owners or editors can add them. |

| Source | URL | Use |
|---|---|---|
| Hilton Guam Resort & Spa | <https://www.hiltonguamresort.com/dining-venues/islander-terrace> | Islander Terrace: buffet days, hours, adult prices |
| Dusit Thani Guam Resort | <https://www.dusit.com/dusitthani-guamresort/dining/aqua/> | Aqua: buffet days, hours, adult prices |
| Lotte Hotel Guam | <https://lottehotel.com/guam-hotel/en/dining/restaurant-la-seine.html> | La Seine: hours, breakfast price (dinner prices are monthly, not used) |
| OpenTable (restaurant's own listing) | <https://www.opentable.com/r/taste-tamuning> | Taste (Westin): buffet days, hours, adult prices |
| TableCheck (Hyatt's booking page) | <https://www.tablecheck.com/en/shops/hyatt-regency-guam-cafe-kitchen/reserve> | Café Kitchen: breakfast buffet hours and price |
| TableCheck (Hyatt's booking page) | <https://www.tablecheck.com/en/shops/hyatt-regency-guam-niji/reserve> | Niji: buffet days, hours, adult prices |
| The Tsubaki Tower | <https://tsubakitower.kenhotels.com/dining/casa-oceano/> | Casa Oceano: hours, closed days, adult prices |
| OpenTable (restaurant's own listing) | <https://www.opentable.com/r/the-palm-cafe-tumon> | The Palm Café (Dusit Beach Resort): buffet days, hours, adult prices |
| Crowne Plaza Resort Guam | <https://guam.crowneplaza.com/offers/august2026/> | The Terrace: buffet days, hours, adult prices (August 2026 offers page; the restaurant page gives hours only) |
| OpenTable (restaurant's own listing) | <https://www.opentable.com/r/prego-barbecue-tamuning> | Prego (Westin): weekday lunch buffet hours and price |
| Hotel Nikko Guam | <https://en.nikkoguam.com/restaurant/magellan/> | Magellan: buffet days and hours (no price published) |
| Hotel Nikko Guam | <https://en.nikkoguam.com/restaurant/toh_lee/> | Toh-Lee: buffet days and hours (no price published) |
| TableCheck (RIHGA's booking page) | <https://www.tablecheck.com/rihga-royal-laguna-guam-la-cascata/reserve> | La Cascata: buffet days and hours (no price published) |
| Visit Guam (Guam Visitors Bureau) | <https://www.visitguam.com/listing/ban-thai/3063/> | Ban Thai: lunch buffet and Sunday brunch days and hours (no price published) |

## 8g. Food glossary (added 2026-11-26)

The CHamoru food glossary (`/dishes/glossary/`, English audience idea E26)
has 25 short entries in `data/glossary.php`, with Japanese and Korean
definitions in `data/translations/*.php`. The text is our own words
(CLAUDE.md rule 3); the facts in it (what a dish is, how it is made, what a
word means) come from the pages below, which were read by hand on
2026-11-26, not fetched by an import. Each entry shows its source link on
the page. Entries name no restaurants and give no counts. Pages already
registered in §8c (Guampedia kelaguen, red rice, kådon pika, empanåda,
lumpia, tinaktak, titiyas, latiya and fiesta table pages, Annie's Chamorro
Kitchen and Stars and Stripes Guam) are used again.

| Source | URL |
|---|---|
| Guampedia | <https://www.guampedia.com/chalakiles-recipe/> |
| Guampedia | <https://www.guampedia.com/bonelos-aga-recipe/> |
| Guampedia | <https://www.guampedia.com/bonelos-dago-recipe/> |
| Guampedia | <https://www.guampedia.com/tamales-gisu-red-and-white-tamale/> |
| Guampedia | <https://www.guampedia.com/estufao-recipe/> |
| Guampedia | <https://www.guampedia.com/gollai-hagon-suni-taro-leaves-in-coconut-cream/> |
| Guampedia | <https://www.guampedia.com/gollai-appan-starchy-vegetables-in-reduced-coconut-cream/> |
| Wikipedia | <https://en.wikipedia.org/wiki/Guyuria> |
| Wikipedia | <https://en.wikipedia.org/wiki/Kalamai_(dessert)> |
| National Park Service (War in the Pacific NHP) | <https://home.nps.gov/wapa/learn/nature/breadfruit.htm> |
| University of Guam Cooperative Extension | <https://www.uog.edu/_resources/files/extension/publications/Achiote.pdf> |
| Visit Guam (Guam Visitors Bureau) | <https://www.visitguam.com/events/festivals/donne-festival/> |
## 8h. Restaurants' own websites, menu and order links (added 2026-11-27)

The monthly link sweep (`wp guam-restaurants run-job link-sweep`,
`Monitoring\Link_Sweep`, docs/scheduling.md) checks that the website, the
owner's menu links and the premium order or reservation button on each
published listing still open. These links already come from OSM, the
Foursquare extract or the owner; the sweep adds no new source of facts.

- **Robots rules.** Before any page on a site, it reads that site's
  `robots.txt` (once per run) and skips pages the file disallows for our
  user agent (`GUAM_RESTAURANTS_USER_AGENT`, default
  `guam-restaurants-core/<version> (+site address)`) or for `*`, following
  RFC 9309 <https://www.rfc-editor.org/rfc/rfc9309>: a missing file (HTTP
  4xx) allows everything; a file that answers 5xx or 429 disallows
  everything.
- **Not checked at all:** Facebook and Instagram pages, whose robots.txt
  files forbid automated access (<https://www.facebook.com/robots.txt>,
  <https://www.instagram.com/robots.txt>); addresses on private networks.
- **Polite rate.** One request at a time, 2 seconds apart and 10 seconds
  apart for the same site; a HEAD request first and one GET only if HEAD
  fails; at most 400 links a run, so a run takes well under an hour.
- **Stored:** only our own result per link (date checked, verdict, HTTP
  status, a short reason) in hidden post meta. No page content is kept.
- **Output:** review queue items only (`broken_link`, or `closure_signal`
  from the Foursquare extract). Nothing on the public site changes until an
  administrator decides.

## 9. Data policy table

| Data | Source | Policy | Expiry / refresh |
|---|---|---|---|
| Restaurant name, coordinates, cuisine, address, phone, website, hours | OSM (ODbL) | **Stored permanently** in a separate OSM layer, with attribution and share-alike | Re-import weekly |
| Mall polygons | OSM | **Stored permanently** | Re-import monthly |
| Name, coordinates, address, phone, website, email, Facebook and Instagram links, category, closed date | FSQ OS Places (Apache 2.0) | **Stored permanently**, only where the listing has no value (OSM, owners and editors win); email shown to administrators only | Each release, re-run `import-fsq` |
| Village boundaries | Census TIGER/Line (CC0) | **Stored permanently** | Yearly |
| Award year, category, placing, source URL | Pika's Best (PDN) | **Stored permanently** as facts | Yearly, after winners announced |
| Editorial copy, highlights, owner submissions, ad and sponsor data | First-party | **Stored permanently** | n/a |
| Google place ID | Google | **Stored permanently** | n/a |
| Google lat/lng | Google | **Cached with expiry** (30 days), never used for village/mall tagging | 30 days |
| Yelp business ID | Yelp | **Stored** for back-end matching only | Delete on termination |
| Yelp rating, count, excerpts, details | Yelp | **Cached with expiry**, 24 hours max | 24 hours |
| Foursquare place ID | Foursquare API | **Stored permanently** (performance only) | n/a |
| Match confidence per source (our own score from name similarity and distance) | First-party | **Stored permanently** | Each match run |
| Monthly API call counts per billing unit and page-view spend (numbers only) | First-party | **Stored**, current month | Monthly |
| Google rating, count, reviews, phone, website, hours, summaries | Google | **Fetched live** per view, never stored (phone, website and hours come in the same Place Details Enterprise request as the rating) | n/a |
| Foursquare rating, hours, tips, photos | Foursquare API | **Fetched live** per view (pay-as-you-go) | n/a |
| Map tiles | OpenFreeMap by default, or MapTiler Cloud (Flex) via `GUAM_RESTAURANTS_MAP_STYLE_URL`; Google Maps Embed on pages with Google content | **Fetched live** in the visitor's browser | n/a |
| Corrections and owner listing requests | Visitors and owners via the correction form | Stored privately in the review queue; only verified facts are published, with a source | Kept in the queue |
| Listing view counts | Our own site (anonymous daily counts) | Stored, aggregate only | 400 days |
| Street photo and its credit (Mapillary image id, photographer's user name, date taken, distance) | Mapillary (CC BY-SA 4.0) | **Stored permanently** in the media library, always shown with the Mapillary logo and credit | When an editor runs `street-photos --refresh` or removes it |
| Instagram and Facebook post and page links | The restaurant's own accounts (links from Foursquare or editors) | **Stored** as links only; the posts load in Instagram's and Facebook's frames in the visitor's browser | n/a |
| Visitor and owner photo uploads (reduced copy, dish name, optional dish rating, display name, agreement version) | First-party, under the photo upload agreement | **Stored permanently** after approval; the full-size original is deleted after 30 days; email never stored | n/a |
| Restaurant photo from its own website, with the permission note | Restaurant website, owner's permission | **Stored permanently** as the featured image; removed if the owner asks | n/a |
| Fiesta dates and weekly market days, hours and places, with source URL and date checked | Guampedia, Visit Guam, Stars and Stripes Guam (facts only) | **Stored permanently** in `data/` or the saved option | Yearly for fiestas; check markets every few months |
| Truck stops and holiday hours | Owners and editors | **Stored** on the restaurant; past dates stop showing and are dropped on the next save | n/a |
| Japanese and Korean translations of our own text | First-party (written with Claude) | **Stored** in the plugin's `languages/` and `data/translations/` files | Each translation pass (`docs/translation.md` §4) |

## 10. Research-only references (not data sources)

Competitor pages reviewed for `docs/competitive-analysis.md`
(guamfoody.com, visitguam.com, tableagent.com, wanderlog.com,
honolulumagazine.com, theguamguide.com) are research references, not
data sources. No listing data from them may be imported (CLAUDE.md rules
1 and 3). Legal sources are listed in `docs/legal-and-policy.md`.
Services used but not data sources (SendFox, Matomo, Umami, Plausible,
Google Search Console and Business Profile) are listed with their sources
in `docs/seo-and-analytics.md` and `docs/monetization.md` §8.

## 11. Every URL checked for this document

| URL | Result |
|---|---|
| https://overpass-api.de/api/interpreter | Blocked by network proxy; robots.txt disallows fetch tools |
| https://overpass.kumi.systems, https://overpass.private.coffee, https://maps.mail.ru/osm/tools/overpass | Blocked by network proxy |
| https://nominatim.openstreetmap.org, https://taginfo.openstreetmap.org, https://api.openstreetmap.org | Blocked by network proxy |
| https://wiki.openstreetmap.org/wiki/Overpass_API | Read |
| https://osmfoundation.org/wiki/Licence/Attribution_Guidelines | Read |
| https://developers.google.com/maps/documentation/places/web-service/policies | Read (updated 2026-10-07) |
| https://developers.google.com/maps/documentation/places/web-service/place-details | Read |
| https://developers.google.com/maps/documentation/places/web-service/usage-and-billing | Read |
| https://developers.google.com/maps/billing-and-pricing/pricing | Read |
| https://mapsplatform.google.com/pricing/ | Read |
| https://cloud.google.com/maps-platform/terms | Read (modified 2026-08-26) |
| https://cloud.google.com/maps-platform/terms/maps-service-terms | Read (modified 2026-06-10) |
| https://cloud.google.com/maps-platform/terms/maps-services | Read |
| https://terms.yelp.com/developers/api_terms/ | Read (updated 2026-09-22) |
| https://business.yelp.com/data/products/places-api/ | Read |
| https://docs.developer.yelp.com/docs/display-requirements | Robots disallowed; not read |
| https://docs.developer.yelp.com/docs/fusion-display-requirements | Error |
| https://www.yelp.com/developers/display_requirements, https://www.yelp.com/brand | Robots disallowed; not read |
| https://api.yelp.com | Blocked by network proxy |
| https://www.guamphonebook.com/, https://mobapp.guamphonebook.com/ | Robots disallowed; blocked by network proxy (2026-10-19) |
| https://theguamguide.com/website-terms-use | Read 2026-10-19 |
| https://www.guamtax.com/about/WebsiteDirectoryListing.pdf | Read 2026-10-19; DRT offices only |
| https://huggingface.co/datasets/foursquare/fsq-os-places | Read 2026-10-19 (gated; release layout) |
| https://fsq-os-places-us-east-1.s3.amazonaws.com/ | Listed 2026-10-19; only LICENSE.txt and NOTICE.txt |
| https://foursquare.com/pricing/ | Read |
| https://foursquare.com/legal/terms/apilicenseagreement/ | Read (updated 2024-02-29) |
| https://developer.foursquare.com/docs/usage-guidelines | Read |
| https://docs.foursquare.com/fsq-developers-places/reference/response-fields | Read |
| https://docs.foursquare.com/data-products/docs/fsq-places-open-source | Read |
| https://docs.foursquare.com/data-products/docs/places-os-data-schema | Read |
| https://docs.foursquare.com/developer/docs/pricing-and-billing, https://docs.foursquare.com/developer/docs/attribution | Error |
| https://places-api.foursquare.com | Blocked by network proxy |
| https://dphss.guam.gov/sanitary-permits | Read; no establishment list |
| https://dphss.guam.gov/dphss-divisions/division-environmental-health-deh | Read; no results listed |
| https://www.dphss.guam.gov/reports-resources | Read; three inspection PDFs linked |
| DEH Sanitation Inspection Results 09.08.25–09.28.25 and 03.30.26–04.26.26 PDFs | Read (structure and counts) |
| DEH Sanitation Inspection Results 09.29.25–10.30.25 PDF | Fetch error |
| https://www.mbjguam.com/keeping-guam-safe-public-health-inspection-updates | Read |
| https://catalog.data.gov/dataset/tiger-line-shapefile-2024-state-guam-gu-county-subdivision | Read |
| https://tigerweb.geo.census.gov/arcgis/rest/services/TIGERweb/tigerWMS_Current/MapServer/22/query (STATE='66') | Read 2026-10-10; 20 features (19 villages + undefined) |
| https://www.maptiler.com/cloud/pricing/ | Read 2026-10-10 |
| https://openfreemap.org/, https://openfreemap.org/tos/ | Read 2026-10-10 |
| https://stadiamaps.com/pricing/ | Read 2026-10-10 |
| https://operations.osmfoundation.org/policies/tiles/ | Read 2026-10-10 |
| https://developers.google.com/maps/documentation/embed/usage-and-billing | Read 2026-10-10 |
| https://www2.census.gov/geo/tiger/, https://tigerweb.geo.census.gov | Blocked by network proxy |
| <https://en.wikipedia.org/wiki/Agana_Shopping_Center> | Read 2026-10-26 (page intros) |
| <https://en.wikipedia.org/wiki/Demographics_of_Guam> | Read 2026-10-26 (page intros) |
| <https://en.wikipedia.org/wiki/Guam_Premier_Outlets> | Read 2026-10-26 (page intros) |
| <https://en.wikipedia.org/wiki/Micronesia_Mall> | Read 2026-10-26 (page intros) |
| <https://en.wikipedia.org/wiki/Tinaktak> | Read 2026-10-26 (page intros) |
| <https://en.wikipedia.org/wiki/Villages_of_Guam> | Read 2026-10-26 (page intros) |
| <https://guam.stripes.com/food-drink/taste-of-guam-hafaloha-shaved-ice-mixes-chamorro,-hawaiian-cultures.html> | Read 2026-10-26 (page intros) |
| <https://theguamguide.com/shopping/the-plaza> | Read 2026-10-26 (page intros) |
| <https://www.annieschamorrokitchen.com/apigigi/> | Read 2026-10-26 (page intros) |
| <https://www.guampedia.com/agana-heights/> | Read 2026-10-26 (page intros) |
| <https://www.guampedia.com/agat-hagat/> | Read 2026-10-26 (page intros) |
| <https://www.guampedia.com/asan-maina-assan-maina/> | Read 2026-10-26 (page intros) |
| <https://www.guampedia.com/barrigada/> | Read 2026-10-26 (page intros) |
| <https://www.guampedia.com/chalan-pago-ordot/> | Read 2026-10-26 (page intros) |
| <https://www.guampedia.com/chamorro-food/fiesta-table-overview/> | Read 2026-10-26 (page intros) |
| <https://www.guampedia.com/chicken-tinaktak-recipe/> | Read 2026-10-26 (page intros) |
| <https://www.guampedia.com/dededo-dedidu/> | Read 2026-10-26 (page intros) |
| <https://www.guampedia.com/empanada-recipe/> | Read 2026-10-26 (page intros) |
| <https://www.guampedia.com/finadenne-dipping-sauce/> | Read 2026-10-26 (page intros) |
| <https://www.guampedia.com/hagatna/> | Read 2026-10-26 (page intros) |
| <https://www.guampedia.com/hineksa-agaga-red-rice/> | Read 2026-10-26 (page intros) |
| <https://www.guampedia.com/inarajan-inalahan/> | Read 2026-10-26 (page intros) |
| <https://www.guampedia.com/kelaguen-meat-chicken-or-seafood-with-lemon/> | Read 2026-10-26 (page intros) |
| <https://www.guampedia.com/latiya-vanilla-custard-spongecake/> | Read 2026-10-26 (page intros) |
| <https://www.guampedia.com/lumpia-filipino-eggrolls/> | Read 2026-10-26 (page intros) |
| <https://www.guampedia.com/mangilao/> | Read 2026-10-26 (page intros) |
| <https://www.guampedia.com/mannok-kadon-pika-recipe/> | Read 2026-10-26 (page intros) |
| <https://www.guampedia.com/merizo-malesso/> | Read 2026-10-26 (page intros) |
| <https://www.guampedia.com/mongmong-toto-maite-mongmong-toto-maite/> | Read 2026-10-26 (page intros) |
| <https://www.guampedia.com/piti-piti/> | Read 2026-10-26 (page intros) |
| <https://www.guampedia.com/santa-rita/> | Read 2026-10-26 (page intros) |
| <https://www.guampedia.com/sinajana/> | Read 2026-10-26 (page intros) |
| <https://www.guampedia.com/talofofo-talofofo/> | Read 2026-10-26 (page intros) |
| <https://www.guampedia.com/tamuning/> | Read 2026-10-26 (page intros) |
| <https://www.guampedia.com/titiyas-flatbread/> | Read 2026-10-26 (page intros) |
| <https://www.guampedia.com/umatac-humatak/> | Read 2026-10-26 (page intros) |
| <https://www.guampedia.com/yigo/> | Read 2026-10-26 (page intros) |
| <https://www.guampedia.com/yona-yo-na/> | Read 2026-10-26 (page intros) |
| <https://www.postguam.com/news/local/dusit-now-manages-second-guam-hotel-shopping-center/article_298c20ee-a4a0-11ea-8a9a-afa55b5c8f40.html> | Read 2026-10-26 (page intros) |
| <https://www.postguam.com/news/local/gvb-reports-year-end-tourism-surge/article_91271d71-e3ce-4128-be59-9929cbee7e00.html> | Read 2026-10-26 (page intros) |
| <https://www.postguam.com/news/local/tourism-market-shift-prompts-mall-to-adjust/article_80a9abea-d66f-11e8-888d-3f5379ffd4be.html> | Read 2026-10-26 (page intros) |
| <https://www.visitguam.com/listing/chamorro-village/3734/> | Read 2026-10-26 (page intros) |
| <https://www.visitguam.com/listing/dusit-place/1043/> | Read 2026-10-26 (page intros) |
| <https://www.guampedia.com/guam-fiesta-calendar> | Read 2026-10-27 (fiestas and markets) |
| <https://www.visitguam.com/event/chamorro-village:-wednesday-night-market/518361/> | Read 2026-10-27 (fiestas and markets) |
| <https://guam.stripes.com/food-drink/'buy-local'-at-guam's-agat-tuesday-night-market.html> | Read 2026-10-27 (fiestas and markets) |
| <https://guam.stripes.com/travel/guam-marketplaces-full-of-life-energy-fun.html> | Read 2026-10-27 (fiestas and markets) |
| <https://www.postguam.com/news/local/food-trucks-lose-frequented-spots-at-skinner-plaza/image_251e21c8-79c0-11ec-ba48-17ee25a73e97.html> | Read 2026-10-27 (fiestas and markets) |
| <https://www.guampedia.com/chalakiles-recipe/> | Read 2026-11-26 (food glossary) |
| <https://www.guampedia.com/bonelos-aga-recipe/> | Read 2026-11-26 (food glossary) |
| <https://www.guampedia.com/bonelos-dago-recipe/> | Read 2026-11-26 (food glossary) |
| <https://www.guampedia.com/tamales-gisu-red-and-white-tamale/> | Read 2026-11-26 (food glossary) |
| <https://www.guampedia.com/estufao-recipe/> | Read 2026-11-26 (food glossary) |
| <https://www.guampedia.com/gollai-hagon-suni-taro-leaves-in-coconut-cream/> | Read 2026-11-26 (food glossary) |
| <https://www.guampedia.com/gollai-appan-starchy-vegetables-in-reduced-coconut-cream/> | Read 2026-11-26 (food glossary) |
| <https://www.guampedia.com/finadenne-dipping-sauce/> | Read again 2026-11-26 (food glossary) |
| <https://www.guampedia.com/chamorro-food/fiesta-table-overview/> | Read again 2026-11-26 (food glossary) |
| <https://en.wikipedia.org/wiki/Guyuria> | Read 2026-11-26 (food glossary) |
| <https://en.wikipedia.org/wiki/Kalamai_(dessert)> | Read 2026-11-26 (food glossary) |
| <https://home.nps.gov/wapa/learn/nature/breadfruit.htm> | Read 2026-11-26 (food glossary) |
| <https://www.uog.edu/_resources/files/extension/publications/Achiote.pdf> | Read 2026-11-26 (food glossary) |
| <https://www.visitguam.com/events/festivals/donne-festival/> | Read 2026-11-26 (food glossary) |
| <https://www.hiltonguamresort.com/dining-venues/islander-terrace> | Read 2026-11-26 (buffets): used |
| <https://www.dusit.com/dusitthani-guamresort/dining/aqua/> | Read 2026-11-26 (buffets): used |
| <https://lottehotel.com/guam-hotel/en/dining/restaurant-la-seine.html> | Read 2026-11-26 (buffets): used |
| <https://www.opentable.com/r/taste-tamuning> | Read 2026-11-26 (buffets): used |
| <https://www.tablecheck.com/en/shops/hyatt-regency-guam-cafe-kitchen/reserve> | Read 2026-11-26 (buffets): used |
| <https://www.tablecheck.com/en/shops/hyatt-regency-guam-niji/reserve> | Read 2026-11-26 (buffets): used |
| <https://tsubakitower.kenhotels.com/dining/casa-oceano/> | Read 2026-11-26 (buffets): used |
| <https://www.opentable.com/r/the-palm-cafe-tumon> | Read 2026-11-26 (buffets): used |
| <https://guam.crowneplaza.com/offers/august2026/> | Read 2026-11-26 (buffets): used |
| <https://www.opentable.com/r/prego-barbecue-tamuning> | Read 2026-11-26 (buffets): used |
| <https://en.nikkoguam.com/restaurant/magellan/> | Read 2026-11-26 (buffets): used |
| <https://en.nikkoguam.com/restaurant/toh_lee/> | Read 2026-11-26 (buffets): used |
| <https://www.tablecheck.com/rihga-royal-laguna-guam-la-cascata/reserve> | Read 2026-11-26 (buffets): used |
| <https://www.visitguam.com/listing/ban-thai/3063/> | Read 2026-11-26 (buffets): used |
| <https://guam.crowneplaza.com/restaurant/the-terrace/> | Read 2026-11-26 (buffets): hours, no prices |
| <https://www.visitguam.com/listing/islander-terrace/357/> | Read 2026-11-26 (buffets): older Islander Terrace prices that disagree with Hilton's page; not used |
| <https://www.visitguam.com/listing/islander-terrace/1725/> | Read 2026-11-26 (buffets): older Islander Terrace prices; not used |
| <https://guamportal.com/blog/discover-the-best-guam-buffet-prices-and-indulge-in-mouthwatering-delights> | Read 2026-11-26 (buffets): generic, unverifiable names and prices; not used |
| <https://www.hyatt.com/hyatt-regency/en-US/guamh-hyatt-regency-guam/dining> | Read 2026-11-26 (buffets): Café Kitchen and Niji hours, no prices |
| <https://www.marriott.com/en-us/hotels/gumwi-the-westin-resort-guam/dining/> | Read 2026-11-26 (buffets): Taste hours, no prices |
| <https://www.visitguam.com/listing/la-cascata/365/> | Read 2026-11-26 (buffets): average prices only; not used |
| <https://www.opentable.com/r/la-seine-restaurant-guam-tamuning> | Read 2026-11-26 (buffets): days differ from Lotte's page; Lotte's used |
| <https://guam.stripes.com/travel/crowne-plaza-resort-guam.html> | Read 2026-11-26 (buffets): January 2026 promotion, expired; not used |
| <https://www.guam.co.kr/en/restaurant/category/buffet> | Read 2026-11-26 (buffets): undated travel-agency list; not used |
| <https://v12025.guambusinessmagazine.com/never-too-much-brunch-top-restaurants-on-guam-invite-you-to-indulge-in-their-most-abundant-culinary-presentation-of-the-week/> | Read 2026-11-26 (buffets): 2015 brunch prices, stale; not used |
| <https://www.dusit.com/dusitthani-guamresort/ja/dining/soi/2026-soi-dinner-buffet-aug-nov-2/> | Read 2026-11-26 (buffets): Soi monthly Thai buffet, ends November 2026; not used |
| <https://www.opentable.com/r/rootz-hills-grillhouse-tumon> | Read 2026-11-27 (buffets): no buffet on the listing; not used |
| <https://www.facebook.com/guambuga/> | Not read: Facebook disallows automated fetching (Korean BBQ check) |

## 12. To do before the first import

- [x] Overpass coverage queries: closed. overpass-api.de disallows
  automated fetching in robots.txt and its mirrors are unreachable from the
  research environment. The queries in §1 stay available for manual use.
- [x] Yelp display requirements: closed. Yelp's developer and brand pages
  disallow automated fetching; read them by hand in a browser if Yelp is added.
- [x] DPHSS records request: dropped with the DPHSS decision in §5.
- [x] TIGER Guam villages: confirmed 19 villages (§6), 2026-10-10.
- [x] Attorney review of Google ToS §3.2.3(d)(iii) and Yelp §5(d): cleared, 2026-10-10.
- [x] Map tile provider: OpenFreeMap by default (free, no SLA); MapTiler Cloud Flex or Stadia Maps by setting the style URL (§6a). Sanjay chose OpenFreeMap for launch, 2026-10-10.
