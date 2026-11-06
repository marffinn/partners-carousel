=== Partners Carousel ===
Requires at least: 5.8
Tested up to: 6.6
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv2 or later

Responsive logo slider with per-logo links, autoplay, and complete carousel import/export with embedded logo images.

== Description ==
* Manage logos under "Partners Carousel" in the admin menu: add many at once, drag to reorder, set name, link, new-tab and nofollow per logo.
* Responsive by container width (works in narrow columns and sidebars), with separate logos-per-view for desktop, tablet and mobile.
* Autoplay with pause on hover/focus, infinite loop, arrows, dots, swipe/drag and keyboard support.
* Respects "reduce motion". No jQuery or external libraries on the frontend.
* Inherits your theme's fonts and colours.

== Usage ==
Add [partners_carousel] to any page, post or widget.
Overrides: autoplay, delay, speed, pause_hover, loop, arrows, dots, desktop, tablet, mobile, gap, height, grayscale, border, class.
Example: [partners_carousel autoplay="false" desktop="4" mobile="1" dots="true"]

== Installation ==
Upload the partners-carousel folder to /wp-content/plugins/ (or upload the zip via Plugins > Add New) and activate.

== Import and export ==
Export downloads a JSON backup containing carousel settings, partner order, links, and embedded image files. Import uploads new copies of those images to the WordPress Media Library and replaces the current carousel configuration.
