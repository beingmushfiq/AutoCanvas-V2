import {
  SITE_DESCRIPTION_DEFAULT,
  SITE_TITLE_DEFAULT,
  buildOrganizationGraph,
} from '../../app/seo/seoConfig.ts'
import { usePageMeta } from '../../lib/hooks/usePageMeta.ts'
import { RevealHero } from './landing/RevealHero.tsx'
import { AudienceSection } from './landing/AudienceSection.tsx'
import { FaqSection, FinalCta, IntroStatement } from './landing/ClosingSections.tsx'
import { ExplodedStackScene } from './landing/ExplodedStackScene.tsx'
import { PricingSection } from './landing/PricingSection.tsx'
import { ServicesSection } from './landing/ServicesSection.tsx'
import { PublicLayout } from './PublicLayout.tsx'

/**
 * Public Editorial Studio landing page rendered at `/` for signed-out visitors.
 * Built for human clarity, fast LCP, AEO direct-answer extraction, and GEO citation readiness.
 */
export function LandingPage() {
  usePageMeta({
    title: SITE_TITLE_DEFAULT,
    exactTitle: true,
    description: SITE_DESCRIPTION_DEFAULT,
    path: '/',
    index: true,
    jsonLd: buildOrganizationGraph(),
  })

  // Until the per-visitor demo sandbox is built (next step), the demo button shows the product stack.
  const showStudio = () =>
    document
      .getElementById('studio-scene-title')
      ?.scrollIntoView({ behavior: 'smooth', block: 'start' })

  return (
    <PublicLayout overlay>
      <RevealHero onDemo={showStudio} />
      <ExplodedStackScene />
      <div data-theme="dark" className="relative bg-[#030308] text-fg">
        <IntroStatement />
        <ServicesSection />
        <AudienceSection />
        <PricingSection />
        <FaqSection />
        <FinalCta onDemo={showStudio} />
        {/* The header stays dark until here (the end of the page's dark stage). */}
        <span id="stage-end" />
      </div>
    </PublicLayout>
  )
}
