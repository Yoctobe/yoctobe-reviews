# Yoctobe Reviews

One widget, `[yoctobe_reviews]`, that shows how Yoctobe, Promed HIS and Prolab LIS are rated on Trustpilot, Google, Clutch, G2, Capterra, GetApp and Software Advice, in English and French. The same widget runs on yoctobe.com, promedhis.com and prolablis.com.

A visitor sees one score per platform. A click opens the detail: the Google reviews, or the rating of each product with a link to its listing, and any review quotes.

## Where the numbers come from

| Platform | How it is kept current |
|---|---|
| Trustpilot, G2, Capterra, GetApp, Software Advice, Clutch | The rating and review count are read from the listing's public page twice a day, on the site that holds the numbers. Some of these platforms stop robots: when one refuses the request, or its page holds no score, the saved numbers stay and the settings page says which. Numbers can always be typed, and an embed code pasted. |
| Google | Read from Google in the visitor's browser when the widget comes into view, and kept in that browser for a day. Review text loads when the score is clicked. |

Only the listing links saved in the settings are requested, and only on the platform's own domain.

**The numbers are entered once.** One site holds them (yoctobe.com unless the setting says otherwise). Every other site reads them from it twice a day, from `https://<that site>/wp-json/yoctobe-reviews/v1/listings`, and empties its page cache when they change. On those sites the number fields are shown but cannot be edited.

A platform that rates products (G2, Capterra, GetApp, Software Advice) shows the two products together: the review counts are added and the rating is the average weighted by them. Each product needs its own rating and count for its reviews to be counted.

## Settings

**Settings → Reviews.**

- **Read the numbers from**: the address of the site that holds the numbers. Empty on that site itself.
- **Listing pages**: read the rating and count of each listing from its page twice a day.
- **Last refresh**: what each platform answered at the last reading, and a button to read again now.
- **Google**: API key and Place ID. Enable Maps JavaScript API and Places API (New) in Google Cloud. The key is visible to visitors: restrict it to the website and those two APIs, and set a daily quota. Google's terms do not allow keeping its content; the day-long copy in the visitor's browser is the site owner's decision.
- **Each listing**: rating, review count, link, and an optional embed code.

**Review quotes** (their own menu): quotes copied word for word from Capterra, GetApp or Software Advice, with the link and the date. A quote hides by itself after 12 months, as those directories ask.

## For a connected assistant

With WordPress 6.9 or later the plugin publishes two abilities, for users who can manage options:

- `yoctobe-reviews/get-listings`: the saved numbers, whether this site holds them, and what the last refresh did.
- `yoctobe-reviews/update-listings`: change the rating, count or link of any listing on the site that holds the numbers, and clear the page cache. `"refresh": true` reads the numbers again at once. `"source"` sets which site this one reads its numbers from, and `"pages"` switches the reading of listing pages.

## Shortcode

`[yoctobe_reviews]` or `[yoctobe_reviews lang="fr"]`. Without `lang`, the language is Polylang's current one, then the site's.

The widget takes its colours from the site's `--ph-*` brand tokens when they exist, and neutral slate otherwise.

## Updates

The plugin checks this repository's `main` branch once an hour and installs a higher version by itself, through WordPress's own updater. This works while the repository is public. `GET /wp-json/yoctobe-reviews/v1/update` asks for a check at once.

## Data

Options: `yoctobe_reviews_listings`, `yoctobe_reviews_embeds`, `yoctobe_reviews_google`, `yoctobe_reviews_sync`, `yoctobe_reviews_status`. Removing the plugin deletes them. Review quotes are posts of type `yoctobe_quote` and stay.

The Trustpilot logo and stars, and the platform icons, belong to their owners and are used to name the platforms.
