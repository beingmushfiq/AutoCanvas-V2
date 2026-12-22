import { useEffect } from 'react'
import {
  OG_IMAGE_ALT,
  OG_IMAGE_HEIGHT,
  OG_IMAGE_PATH,
  OG_IMAGE_WIDTH,
  SITE_NAME,
  buildCanonicalUrl,
  getSiteUrl,
} from '../../app/seo/seoConfig.ts'

export interface PageMetaOptions {
  /** Full `<title>` when `exactTitle` is true, otherwise `<title> · AutoCanvas`. */
  title: string
  exactTitle?: boolean
  description?: string
  /** Relative path for canonical & og:url (e.g. `/faq`). */
  path?: string
  /** Set `false` for private/authenticated/admin views (`noindex, nofollow`). */
  index?: boolean
  /** OpenGraph object type (`website` or `article`). */
  ogType?: 'website' | 'article'
  /** Optional structured-data JSON-LD object(s) injected cleanly for this route. */
  jsonLd?: Record<string, unknown> | Record<string, unknown>[]
}

function upsertMeta(attr: 'name' | 'property', key: string, content: string): void {
  let el = document.head.querySelector(`meta[${attr}="${key}"]`)
  if (!el) {
    el = document.createElement('meta')
    el.setAttribute(attr, key)
    document.head.appendChild(el)
  }
  el.setAttribute('content', content)
}

function upsertCanonical(href: string): void {
  let el = document.head.querySelector('link[rel="canonical"]')
  if (!el) {
    el = document.createElement('link')
    el.setAttribute('rel', 'canonical')
    document.head.appendChild(el)
  }
  el.setAttribute('href', href)
}

/**
 * Dynamic route-level SEO, OpenGraph, Twitter/X Card, canonical, robots, and JSON-LD head manager.
 */
export function usePageMeta(options: PageMetaOptions): void {
  const {
    title,
    exactTitle = false,
    description,
    path,
    index = false,
    ogType = 'website',
    jsonLd,
  } = options

  const serializedLd = jsonLd ? JSON.stringify(jsonLd) : ''

  useEffect(() => {
    const fullTitle = exactTitle ? title : `${title} · ${SITE_NAME}`
    document.title = fullTitle

    upsertMeta('name', 'robots', index ? 'index, follow' : 'noindex, nofollow')
    upsertMeta('property', 'og:site_name', SITE_NAME)
    upsertMeta('property', 'og:type', ogType)
    upsertMeta('property', 'og:title', fullTitle)
    upsertMeta('name', 'twitter:card', 'summary_large_image')
    upsertMeta('name', 'twitter:title', fullTitle)

    const ogImageUrl = `${getSiteUrl()}${OG_IMAGE_PATH}`
    upsertMeta('property', 'og:image', ogImageUrl)
    upsertMeta('property', 'og:image:width', String(OG_IMAGE_WIDTH))
    upsertMeta('property', 'og:image:height', String(OG_IMAGE_HEIGHT))
    upsertMeta('property', 'og:image:alt', OG_IMAGE_ALT)
    upsertMeta('name', 'twitter:image', ogImageUrl)
    upsertMeta('name', 'twitter:image:alt', OG_IMAGE_ALT)

    if (description) {
      upsertMeta('name', 'description', description)
      upsertMeta('property', 'og:description', description)
      upsertMeta('name', 'twitter:description', description)
    }

    if (path && index) {
      const canonical = buildCanonicalUrl(path)
      upsertCanonical(canonical)
      upsertMeta('property', 'og:url', canonical)
    }

    // Replace route-scoped JSON-LD cleanly on navigation.
    document.head.querySelectorAll('script[data-ac-ld="route"]').forEach((n) => n.remove())
    const injected: HTMLScriptElement[] = []
    if (serializedLd) {
      const parsed = JSON.parse(serializedLd) as Record<string, unknown> | Record<string, unknown>[]
      const items = Array.isArray(parsed) ? parsed : [parsed]
      for (const item of items) {
        const script = document.createElement('script')
        script.type = 'application/ld+json'
        script.setAttribute('data-ac-ld', 'route')
        script.textContent = JSON.stringify(item)
        document.head.appendChild(script)
        injected.push(script)
      }
    }

    return () => {
      for (const script of injected) script.remove()
    }
  }, [title, exactTitle, description, path, index, ogType, serializedLd])
}
