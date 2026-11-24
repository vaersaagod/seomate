<?php
/**
 * SEOMate plugin for Craft CMS 5.x
 *
 * @link      https://www.vaersaagod.no/
 * @copyright Copyright (c) 2024 Værsågod
 */

namespace vaersaagod\seomate\helpers;

use Craft;
use craft\elements\Asset;
use craft\elements\Entry;
use craft\helpers\ConfigHelper;

use vaersaagod\seomate\SEOMate;

use yii\base\InvalidConfigException;
use yii\caching\TagDependency;

/**
 * SEOMate Helper
 *
 * @author    Værsågod
 * @package   SEOMate
 * @since     1.0.0
 */
class CacheHelper
{
    /**
     * @var string
     */
    public const SEOMATE_TAG = 'seomate_tag';

    /**
     * @var string
     */
    public const ELEMENT_TAG = 'seomate_meta_element_tag';

    /**
     * @var string
     */
    public const ELEMENT_KEY_PREFIX = 'seomate_meta_element';

    /**
     * @var string
     */
    public const TRANSFORM_KEY_PREFIX = 'seomate_transform';

    /**
     * @var string
     */
    public const SITEMAP_INDEX_KEY = 'seomate_sitemap_index';

    /**
     * @var string
     */
    public const ELEMENT_SITEMAP_KEY_PREFIX = 'seomate_element_sitemap';

    /**
     * @var string
     */
    public const SITEMAP_INDEX_TAG = 'seomate_sitemap_index_tag';

    /**
     * @var string
     */
    public const SITEMAP_ELEMENT_TAG = 'seomate_sitemap_element_tag';

    /**
     * @var string
     */
    public const ELEMENT_SITEMAP_CLASS_PREFIX = 'seomate_element_sitemap_class';

    /**
     * @var string
     */
    public const ELEMENT_SITEMAP_HANDLE_PREFIX = 'seomate_element_sitemap_handle';

    /** @var bool */
    private static bool $_requestAllowsCache;

    /** @var bool */
    private static bool $_writesDisabled = false;

    /**
     * @return bool
     * @throws \yii\web\BadRequestHttpException
     */
    public static function getIsCacheEnabled(): bool
    {
        // Read per call, so that a scoped `cacheEnabled` override applies
        if (!SEOMate::getInstance()->getSettings()->cacheEnabled) {
            return false;
        }

        if (!isset(self::$_requestAllowsCache)) {
            $request = Craft::$app->getRequest();
            self::$_requestAllowsCache =
                !$request->getIsConsoleRequest() &&
                !$request->getIsPreview() &&
                !$request->getHadToken() &&
                $request->getSiteToken() === null &&
                ($request->getIsGet() || $request->getIsHead()) &&
                !$request->getIsActionRequest();
        }

        // Never read or write caches while an error page is being rendered
        return self::$_requestAllowsCache && Craft::$app->getErrorHandler()->exception === null;
    }

    /**
     * Runs $callback without writing to SEOMate's caches. Cached data is still read.
     *
     * @param callable $callback
     * @return mixed
     */
    public static function withoutCacheWrites(callable $callback): mixed
    {
        $writesDisabled = self::$_writesDisabled;
        self::$_writesDisabled = true;

        try {
            return $callback();
        } finally {
            self::$_writesDisabled = $writesDisabled;
        }
    }

    /**
     * Clears all SEOMate caches
     */
    public static function clearAllCaches(): void
    {
        $cache = Craft::$app->getCache();
        TagDependency::invalidate($cache, self::SEOMATE_TAG);
    }

    /**
     * Returns the cached meta data (field profile values and additional meta data) for an element,
     * profile and template context, or null on cache miss
     *
     * @param $element
     * @param string $profile
     * @param string $contextHash
     * @return array|null
     * @throws \yii\web\BadRequestHttpException
     */
    public static function getElementMetaCache($element, string $profile, string $contextHash): ?array
    {
        if (!self::getIsCacheEnabled()) {
            return null;
        }
        $cached = Craft::$app->getCache()?->get(self::getElementMetaKey($element, $profile, $contextHash));
        return is_array($cached) ? $cached : null;
    }

    /**
     * Deletes all cached meta data for element
     *
     * @param $element
     */
    public static function deleteMetaCacheForElement($element): void
    {
        $cache = Craft::$app->getCache();
        TagDependency::invalidate($cache, self::getElementTag($element));
    }

    /**
     * Caches the meta data (field profile values and additional meta data) for an element, profile
     * and template context
     *
     * @param $element
     * @param string $profile
     * @param string $contextHash
     * @param array $meta
     * @param TagDependency|null $sourceDependency Craft's cache tags for the elements the meta data was read from
     * @param int|null $sourceDuration Craft's cache duration for the elements the meta data was read from
     * @return void
     * @throws InvalidConfigException
     * @throws \yii\web\BadRequestHttpException
     */
    public static function setElementMetaCache($element, string $profile, string $contextHash, array $meta, ?TagDependency $sourceDependency = null, ?int $sourceDuration = null): void
    {
        if (!self::getIsCacheWriteEnabled()) {
            return;
        }

        $dependency = new TagDependency([
            'tags' => self::mergeSourceTags([
                self::SEOMATE_TAG,
                self::ELEMENT_TAG,
                self::getElementTag($element),
            ], $sourceDependency),
        ]);

        Craft::$app->getCache()?->set(self::getElementMetaKey($element, $profile, $contextHash), $meta, self::getCacheDuration($sourceDuration), $dependency);
    }

    /**
     * Returns null. Meta data is cached per profile and template context; use getElementMetaCache() instead.
     *
     * @param $element
     * @return array|null
     * @deprecated in 3.4.0. Always returns null.
     */
    public static function getMetaCacheForElement($element): ?array
    {
        Craft::$app->getDeprecator()->log(__METHOD__, '`CacheHelper::getMetaCacheForElement()` has been deprecated, and always returns null. Use `CacheHelper::getElementMetaCache()` instead.');
        return null;
    }

    /**
     * Does nothing. Meta data is cached per profile and template context; use setElementMetaCache() instead.
     *
     * @param $element
     * @param $meta
     * @return void
     * @deprecated in 3.4.0. Does nothing.
     */
    public static function setMetaCacheForElement($element, $meta): void
    {
        Craft::$app->getDeprecator()->log(__METHOD__, '`CacheHelper::setMetaCacheForElement()` has been deprecated, and does nothing. Use `CacheHelper::setElementMetaCache()` instead.');
    }

    /**
     * Returns the cached transformed URLs for an asset, keyed by transform hash
     *
     * @param Asset $asset
     * @return array<string, string>
     * @throws \yii\web\BadRequestHttpException
     */
    public static function getTransformedUrlsCache(Asset $asset): array
    {
        if (!self::getIsCacheEnabled()) {
            return [];
        }
        $cached = Craft::$app->getCache()?->get(self::getTransformKey($asset));
        return is_array($cached) ? $cached : [];
    }

    /**
     * Caches the transformed URLs for an asset, keyed by transform hash. The key includes the asset's
     * update and file modification dates, so saving or replacing the asset leaves the entry unused.
     *
     * @param Asset $asset
     * @param array<string, string> $urls
     * @return void
     * @throws InvalidConfigException
     * @throws \yii\web\BadRequestHttpException
     */
    public static function setTransformedUrlsCache(Asset $asset, array $urls): void
    {
        if (empty($urls) || !self::getIsCacheWriteEnabled()) {
            return;
        }

        $dependency = new TagDependency([
            'tags' => [self::SEOMATE_TAG],
        ]);

        Craft::$app->getCache()?->set(self::getTransformKey($asset), $urls, self::getCacheDuration(), $dependency);
    }

    /**
     * Checks if cache for sitemap index exists
     *
     * @param $siteId
     * @return bool
     * @throws \yii\web\BadRequestHttpException
     */
    public static function hasCacheForSitemapIndex($siteId): bool
    {
        if (!self::getIsCacheEnabled()) {
            return false;
        }
        return (bool)Craft::$app->getCache()?->get(self::SITEMAP_INDEX_KEY . '_site' . $siteId);
    }

    /**
     * Returns cached sitemap index
     *
     * @param $siteId
     * @return mixed
     * @throws \yii\web\BadRequestHttpException
     */
    public static function getCacheForSitemapIndex($siteId): mixed
    {
        if (!self::getIsCacheEnabled()) {
            return false;
        }
        return Craft::$app->getCache()?->get(self::SITEMAP_INDEX_KEY . '_site' . $siteId);
    }

    /**
     * Deletes sitemap index cache
     *
     * @param $siteId
     */
    public static function deleteCacheForSitemapIndex($siteId): void
    {
        Craft::$app->getCache()?->delete(self::SITEMAP_INDEX_KEY . '_site' . $siteId);
    }

    /**
     * Creates cache for sitemap index
     *
     * @param $siteId
     * @param $data
     * @param TagDependency|null $sourceDependency Craft's cache tags for the elements the sitemap index was built from
     * @param int|null $sourceDuration Craft's cache duration for the elements the sitemap index was built from
     * @return void
     * @throws InvalidConfigException
     * @throws \yii\web\BadRequestHttpException
     */
    public static function setCacheForSitemapIndex($siteId, $data, ?TagDependency $sourceDependency = null, ?int $sourceDuration = null): void
    {
        if (!self::getIsCacheWriteEnabled()) {
            return;
        }

        $dependency = new TagDependency([
            'tags' => self::mergeSourceTags([
                self::SEOMATE_TAG,
                self::SITEMAP_ELEMENT_TAG,
            ], $sourceDependency),
        ]);

        Craft::$app->getCache()?->set(self::SITEMAP_INDEX_KEY . '_site' . $siteId, $data, self::getCacheDuration($sourceDuration), $dependency);
    }

    /**
     * Checks if cache for element sitemap exists
     *
     * @param $siteId
     * @param $handle
     * @param $page
     * @return bool
     * @throws \yii\web\BadRequestHttpException
     */
    public static function hasCacheForElementSitemap($siteId, $handle, $page): bool
    {
        if (!self::getIsCacheEnabled()) {
            return false;
        }
        return (bool)Craft::$app->getCache()?->get(self::getElementSitemapKey($siteId, $handle, $page));
    }

    /**
     * Returns cache for element sitemap
     *
     * @param $siteId
     * @param $handle
     * @param $page
     * @return mixed
     * @throws \yii\web\BadRequestHttpException
     */
    public static function getCacheForElementSitemap($siteId, $handle, $page): mixed
    {
        if (!self::getIsCacheEnabled()) {
            return false;
        }
        return Craft::$app->getCache()?->get(self::getElementSitemapKey($siteId, $handle, $page));
    }

    /**
     * Deletes all element sitemaps
     */
    public static function deleteCacheForAllElementSitemaps(): void
    {
        $cache = Craft::$app->getCache();
        TagDependency::invalidate($cache, self::SITEMAP_ELEMENT_TAG);
    }

    /**
     * Deletes element sitemaps by element
     *
     * @param $element
     */
    public static function deleteCacheForElementSitemapsByElement($element): void
    {
        $elementClass = $element::class;
        $siteId = $element->siteId ?? null;

        $cache = Craft::$app->getCache();
        TagDependency::invalidate($cache, self::getElementSitemapTagForClass($siteId, $elementClass));
    }

    /**
     * Creates cache for element sitemap
     *
     * @param $siteId
     * @param $data
     * @param $handle
     * @param $definition
     * @param $page
     * @param TagDependency|null $sourceDependency Craft's cache tags for the elements the sitemap was built from
     * @param int|null $sourceDuration Craft's cache duration for the elements the sitemap was built from
     * @return void
     * @throws InvalidConfigException
     * @throws \yii\web\BadRequestHttpException
     */
    public static function setCacheForElementSitemap($siteId, $data, $handle, $definition, $page, ?TagDependency $sourceDependency = null, ?int $sourceDuration = null): void
    {
        if (!self::getIsCacheWriteEnabled()) {
            return;
        }

        $tags = array_merge([self::SEOMATE_TAG, self::SITEMAP_ELEMENT_TAG], self::getElementSitemapTags($siteId, $handle, $definition));

        $dependency = new TagDependency([
            'tags' => self::mergeSourceTags($tags, $sourceDependency),
        ]);

        Craft::$app->getCache()?->set(self::getElementSitemapKey($siteId, $handle, $page), $data, self::getCacheDuration($sourceDuration), $dependency);
    }

    /**
     * Returns true if caching is enabled, and writes aren't disabled by withoutCacheWrites()
     *
     * @return bool
     * @throws \yii\web\BadRequestHttpException
     */
    private static function getIsCacheWriteEnabled(): bool
    {
        return !self::$_writesDisabled && self::getIsCacheEnabled();
    }

    /**
     * Returns the cache duration in seconds, capped by the duration Craft collected for the source
     * elements
     *
     * @param int|null $sourceDuration
     * @return int
     * @throws InvalidConfigException
     */
    private static function getCacheDuration(?int $sourceDuration = null): int
    {
        $cacheDuration = ConfigHelper::durationInSeconds(SEOMate::getInstance()->getSettings()->cacheDuration);

        if (!$sourceDuration) {
            return $cacheDuration;
        }

        // Craft caps the duration at its own cacheDuration setting, so the expiry date of a source
        // element can't be told apart from that cap. Never cache for longer than Craft reports.
        return $cacheDuration > 0 ? min($cacheDuration, $sourceDuration) : $sourceDuration;
    }

    /**
     * Adds Craft's cache tags for the source elements, so that saving, deleting or restoring any of
     * them invalidates the cache
     *
     * @param string[] $tags
     * @param TagDependency|null $sourceDependency
     * @return string[]
     */
    private static function mergeSourceTags(array $tags, ?TagDependency $sourceDependency): array
    {
        if ($sourceDependency === null) {
            return $tags;
        }

        return array_values(array_unique(array_merge($tags, (array)$sourceDependency->tags)));
    }

    /**
     * Creates key for element meta, per site, element, profile and template context
     *
     * @param $element
     * @param string $profile
     * @param string $contextHash
     * @return string
     */
    private static function getElementMetaKey($element, string $profile, string $contextHash): string
    {
        $site = Craft::$app->getSites()->getSiteById($element->siteId, true);
        return self::ELEMENT_KEY_PREFIX . '_' . ($site->handle ?? 'unknown') . '_' . $element->id . '_profile_' . $profile . '_' . $contextHash;
    }

    /**
     * Creates key for an asset's transformed URLs
     *
     * @param Asset $asset
     * @return string
     */
    private static function getTransformKey(Asset $asset): string
    {
        return self::TRANSFORM_KEY_PREFIX . '_' . $asset->id . '_site' . $asset->siteId
            . '_' . ($asset->dateUpdated?->getTimestamp() ?? 0) . '_' . ($asset->dateModified?->getTimestamp() ?? 0);
    }

    /**
     * Creates tag for all cached meta data for an element, in all sites
     *
     * @param $element
     * @return string
     */
    private static function getElementTag($element): string
    {
        return self::ELEMENT_TAG . '_' . $element->id;
    }

    /**
     * Creates key for element sitemap
     *
     * @param $siteId
     * @param $handle
     * @param $page
     * @return string
     */
    private static function getElementSitemapKey($siteId, $handle, $page): string
    {
        return self::ELEMENT_SITEMAP_KEY_PREFIX . '_' . $handle . '_' . $page . '_site' . $siteId;
    }

    /**
     * Gets tags for element sitemaps based on definition
     *
     * @param $siteId
     * @param $handle
     * @param $definition
     * @return array
     */
    private static function getElementSitemapTags($siteId, $handle, $definition): array
    {
        $tags = [];

        if (isset($definition['elementType']) && class_exists($definition['elementType'])) {
            $elementClass = $definition['elementType'];
        } else {
            $elementClass = Entry::class;
        }

        $tags[] = self::getElementSitemapTagForClass($siteId, $elementClass);
        $tags[] = self::ELEMENT_SITEMAP_HANDLE_PREFIX . '_' . $handle . '_site' . $siteId;

        // tbd : add more specific tags for criteria params?

        return $tags;
    }

    /**
     * Creates tag for element
     *
     * @param $siteId
     * @param $class
     * @return string
     */
    private static function getElementSitemapTagForClass($siteId, $class): string
    {
        return self::ELEMENT_SITEMAP_CLASS_PREFIX . '_' . str_replace('\\', '-', $class) . '_site' . $siteId;
    }
}
