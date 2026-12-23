import { useState } from 'react'
import {
  SITE_DESCRIPTION_DEFAULT,
  SITE_TITLE_DEFAULT,
  buildOrganizationGraph,
} from '../../app/seo/seoConfig.ts'
import { usePageMeta } from '../../lib/hooks/usePageMeta.ts'
import { DemoLauncher } from '../demo/DemoLauncher.tsx'
import { AudienceSection } from './landing/AudienceSection.tsx'
import { FaqSection, FinalCta, IntroStatement } from './landing/ClosingSections.tsx'
import { HeroSection } from './landing/HeroSection.tsx'
import { PricingSection } from './landing/PricingSection.tsx'
import { ServicesSection } from './landing/ServicesSection.tsx'
import { StepsSection } from './landing/StepsSection.tsx'
import { PublicLayout } from './PublicLayout.tsx'

/**
 * Public landing page at `/` for signed-out visitors (DESIGN_CONTRACT §9): light, with real product
 * screenshots of the fictional demo workspace, one scroll reveal, and the facts answer engines quote.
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

  const [demoOpen, setDemoOpen] = useState(false)
  const openDemo = () => setDemoOpen(true)

  return (
    <PublicLayout>
      <HeroSection onDemo={openDemo} />
      <StepsSection />
      <div className="border-t border-border">
        <IntroStatement />
      </div>
      <ServicesSection />
      <AudienceSection />
      <PricingSection />
      <FaqSection />
      <FinalCta onDemo={openDemo} />
      <DemoLauncher open={demoOpen} onOpenChange={setDemoOpen} />
    </PublicLayout>
  )
}
