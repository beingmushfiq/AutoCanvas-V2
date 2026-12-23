import { useState } from 'react'
import { useSmoothScroll } from './landing/useSmoothScroll.ts'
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
import { StorySection } from './landing/StorySection.tsx'
import { ClipsSection } from './landing/ClipsSection.tsx'
import { DemoTeaser } from './landing/DemoTeaser.tsx'
import { NightBlock } from './landing/NightBlock.tsx'
import { PublicLayout } from './PublicLayout.tsx'

/**
 * Public landing page at `/` for signed-out visitors (DESIGN_CONTRACT §9, D-236): a light hero with
 * the animated product story, a day-to-night scroll into the pinned how-it-works story, real screen
 * recordings and the live demo teaser, then back to day for services, pricing and the FAQ.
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
  const [night, setNight] = useState(false)
  const openDemo = () => setDemoOpen(true)
  useSmoothScroll()

  return (
    <PublicLayout night={night}>
      <HeroSection onDemo={openDemo} />
      <NightBlock onUnderHeader={setNight}>
        <StorySection />
        <ClipsSection />
        <DemoTeaser onDemo={openDemo} />
      </NightBlock>
      <IntroStatement />
      <ServicesSection />
      <AudienceSection />
      <PricingSection />
      <FaqSection />
      <FinalCta onDemo={openDemo} />
      <DemoLauncher open={demoOpen} onOpenChange={setDemoOpen} />
    </PublicLayout>
  )
}
