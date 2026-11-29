# ZuidWest Regiobalans

WordPress plugin that shows how published posts are spread over the regions. It answers questions like "how many posts did we write about Moerdijk this month, and how does that compare to Zundert?".

It replaces the `regiobalans.php` mu-plugin on zuidwestupdate.nl.

## What it shows

The plugin adds a page under Tools → Regiobalans and a dashboard widget.

The page lists the hoofdregio's with posts in a year or a month, each with its subregio's. It shows the number of posts, their share of the total and a top 10. Regions without posts in that period are left out. The CSV export has the same numbers. It uses semicolons and a UTF-8 BOM for Excel with Dutch settings.

The widget shows the current month and the top 5 hoofdregio's. Only users who can open the page see the link to it.

Editors and administrators can open the page (`edit_others_posts`). Every user who can see the dashboard sees the widget.

## How it counts

The regions come from the hierarchical `regio` taxonomy, which the theme registers. Top-level terms are hoofdregio's. Their direct children are subregio's. Terms below that level are not counted.

A post counts when it is a published `post` with a post date in the chosen period. The date is in site time. A post published just after midnight on the 1st counts in the new month.

A hoofdregio's number is its own posts plus the posts of its subregio's. A post in two regions counts in both, also when one is the hoofdregio of the other. So the numbers can add up to more than the number of posts. The percentages are shares of that sum.

When the numbers cannot be loaded, the page and the widget say so. The cause goes to the PHP error log.

## Requirements

- WordPress 7.1 or higher
- PHP 8.4 or higher
- A hierarchical `regio` taxonomy, registered by the theme

## Installation

1. Download the latest release from [GitHub Releases](https://github.com/oszuidwest/zw-regiobalans/releases)
2. Upload the ZIP file via WordPress Admin → Plugins → Add New → Upload Plugin
3. Activate the plugin

There are no settings.

## Development

```bash
composer install
composer quality   # PHPCS and PHPStan

npm ci
npm run lint       # CSS
npm run env:start  # WordPress 7.1.5 in wp-env
npm run env:composer
npm run test:php   # Integration tests
npm run pot        # Regenerate languages/zw-regiobalans.pot
```

wp-env names the plugin folder after the checkout, so clone the repository into a folder called `zw-regiobalans`.

## License

GPL-2.0-or-later
