# SEOMate Changelog

## 3.4.0 - 2026-11-24

> [!IMPORTANT]
> SEOMate now supports `spatie/schema-org` 5.x, which Composer can install when you update on PHP 8.4 or later. Version 5 removes the `Quantity` type, since schema.org now treats quantities as plain values like `'3 kg'`, so templates that call `craft.schema.quantity()` and PHP code that uses `Spatie\SchemaOrg\Quantity` throw an error. `Distance`, `Duration`, `Energy` and `Mass` no longer implement `ThingContract`, but properties like `name` and `description` can still be set on them. To stay on 4.x, require `spatie/schema-org:^4.0.2` in your project's `composer.json`.

### Fixed
- Fixed an issue where values returned by `additionalMeta` closures were parsed as Twig.
- Fixed `seomate.config` overrides so that they only apply to the meta hook or `craft.seomate.getMeta()` call that received them.
- Fixed an issue where saving an element didn't clear all of its cached meta data.
- Fixed an issue where SEOMate could cache meta data and sitemaps for requests with a site token.
- Fixed an issue where error pages could output meta data for the matched element.
- Fixed element sitemap URLs so that only configured sitemaps and valid page numbers are accepted, and empty pages aren't cached.
- Fixed an issue where SEO preview responses could be cached.
- Fixed sitemap submission so that requests time out.
- Fixed an issue where some request paths could produce an invalid canonical URL.
- Fixed an issue where cached meta data wasn't cleared when elements it was read from were changed, deleted or expired.
- Fixed an issue where cached sitemaps weren't cleared when listed elements were deleted or expired.
- Fixed SEO preview authorization so that it uses the same checks as Craft's element edit pages.
- Fixed an error that occurred when `altTextFieldHandle` was set and an image meta value was a URL.
- Fixed an issue where a sitemap could be served empty while its cache was being cleared.
- Fixed PHP 8.4 deprecation notices.
- Fixed an issue where image meta values set to a URL were left out when Imager X wasn't used.
- Fixed some template override issues.

### Changed
- Changed meta tag rendering so that all keys and values are HTML-encoded, including URLs and array values. Custom `tagTemplateMap` templates should no longer escape `key` and `value` themselves.
- Changed the meta cache to store values from elements' field profiles and `additionalMeta` per element and template, and to cache transformed image URLs separately. Template overrides, `defaultMeta` and the site name are now evaluated on every request.
- Changed SEOMate to not read or write its caches for non-GET requests, action requests and error pages.
- Changed the meta and sitemap caches so that they're never kept longer than Craft's `cacheDuration` setting.
- Changed `CacheHelper::getMetaCacheForElement()` and `CacheHelper::setMetaCacheForElement()` so that they're deprecated, and no longer read or write the meta cache. Use `CacheHelper::getElementMetaCache()` and `CacheHelper::setElementMetaCache()` instead.
- Changed the `spatie/schema-org` requirement to `^3.23.2|^4.0.2|^5.0.2`, adding support for 4.x and 5.x.

## 3.3.2 - 2026-11-01
### Fixed
- Fixed an issue where element sitemaps could be slow to generate on multi-site installs with many alternates (fixes #106, thanks @zalito12).   

## 3.3.1 - 2026-07-03
### Fixed
- Fixed a security issue where SEO previews could be accessed anonymously, exposing meta data for non-public elements.
- Fixed a security issue where the sitemap submit action could be triggered anonymously.
- Fixed an issue where sitemap URL values were not XML-escaped, producing invalid XML for URLs containing ampersands.

## 3.3.0 - 2026-04-14
### Fixed
- Fixed a TOCTOU race condition that could cause a TypeError exception with non-file cache backends (e.g. Redis). Thanks @daltonrooney!
- Removed `CacheHelper::hasMetaCacheForElement()`

## 3.2.0 - 2025-07-02
### Added
- Added short syntax support for nested objects (`'someObject.someProperty'`), enabling support for Content Block fields (among other things).

## 3.1.1 - 2024-09-05
### Fixed 
- Fixed a regression error introduced in 3.1.0, where SEOMate could fail to render sitemap priority values

## 3.1.0 - 2024-08-24
### Changed
- SEOMate now strips preview and token params from canonical and alternate URLs
- SEOMate now uses elements' canonical ID when querying for alternates
- SEOMate no longer reads or writes to the meta or sitemap caches for preview and/or tokenized requests
### Added
- Added `seomate.home` (the current site's URL, stripped of preview and token params)

## 3.0.0 - 2024-08-02
### Added
- Added support for [object templates](https://craftcms.com/docs/5.x/system/object-templates.html) and PHP closures in default meta and field profile definitions. 
- Added the ability to create field profiles specific to a particular section, entry type, category group or Commerce product type ([#86](https://github.com/vaersaagod/seomate/pull/86))
- Added the ability to be specific in the `previewEnabled` setting about which sections, entry types, category groups and/or Commerce product types should be SEO-previewable
- Added support for custom meta templates and template overrides in SEO Preview to categories, nested entries and Commerce products, in addition to regular ol' section entries 
- Added support for PHP closures returning `true` or `false` for the `outputAlternate` config setting
### Changed
- Bumped the `craftcms/cms` requirement to `^5.0.0`
- Removed support for the "SEO Preview" for elements using legacy live preview
### Fixed
- Fixed several cases where SEOMate could attempt to use string values as callables
