import { type RouteObject } from 'react-router'
import { TestNetworkConsentPage } from '../features/connections/TestNetworkConsentPage.tsx'
import { ForgotPasswordPage } from '../features/auth/ForgotPasswordPage.tsx'
import { RequireAuth } from '../features/auth/RequireAuth.tsx'
import { ResetPasswordPage } from '../features/auth/ResetPasswordPage.tsx'
import { SignInPage } from '../features/auth/SignInPage.tsx'
import { SignUpPage } from '../features/auth/SignUpPage.tsx'
import { VerifyEmailPage } from '../features/auth/VerifyEmailPage.tsx'
import { BrandDetailPage } from '../features/brands/BrandDetailPage.tsx'
import { BrandsPage } from '../features/brands/BrandsPage.tsx'
import { HomePage } from '../features/home/HomePage.tsx'
import { AcceptInvitationPage } from '../features/invitations/AcceptInvitationPage.tsx'
import { CampaignPage } from '../features/ugc/CampaignPage.tsx'
import { DeliverablePage } from '../features/ugc/DeliverablePage.tsx'
import { NotificationsPage } from '../features/notifications/NotificationsPage.tsx'
import { AdminPage } from '../features/admin/AdminPage.tsx'
import { UgcStudioPage } from '../features/ugc/UgcStudioPage.tsx'
import { GrowthPage } from '../features/growth/GrowthPage.tsx'
import { CrmPage } from '../features/crm/CrmPage.tsx'
import { LocalPresencePage } from '../features/local/LocalPresencePage.tsx'
import { ReviewsPage } from '../features/local/ReviewsPage.tsx'
import { SitePage } from '../features/websites/SitePage.tsx'
import { WebsitesPage } from '../features/websites/WebsitesPage.tsx'
import { WhatsAppPage } from '../features/whatsapp/WhatsAppPage.tsx'
import { LandingRedirect } from './pages/LandingRedirect.tsx'
import { AdvertisingPage } from '../features/advertising/AdvertisingPage.tsx'
import { AutomationRulesPage } from '../features/advertising/AutomationRulesPage.tsx'
import { CreativeStudioPage } from '../features/advertising/CreativeStudioPage.tsx'
import {
  AdLeadsPage,
  AudiencesPage,
  ConversionTrackingPage,
} from '../features/advertising/GrowthCenterPage.tsx'
import { PlatformWorkspacePage } from '../features/advertising/PlatformWorkspacePage.tsx'
import { UnifiedBuilderPage } from '../features/advertising/UnifiedBuilderPage.tsx'
import { AgencyPage } from '../features/agency/AgencyPage.tsx'
import { BillingPage } from '../features/billing/BillingPage.tsx'
import { SimulatedCheckoutPage } from '../features/billing/SimulatedCheckoutPage.tsx'
import { AutomationPage } from '../features/automation/AutomationPage.tsx'
import { WorkflowEditorPage } from '../features/automation/WorkflowEditorPage.tsx'
import { AnalyticsPage } from '../features/analytics/AnalyticsPage.tsx'
import { InboxPage } from '../features/inbox/InboxPage.tsx'
import { AiStudioPage } from '../features/ai/AiStudioPage.tsx'
import { CalendarPage } from '../features/calendar/CalendarPage.tsx'
import { ComposerPage } from '../features/content/ComposerPage.tsx'
import { LibraryPage } from '../features/content/LibraryPage.tsx'
import { DiscoverPage } from '../features/feed/DiscoverPage.tsx'
import { SocialHubPage } from '../features/feed/SocialHubPage.tsx'
import { ModulePlaceholderPage } from '../features/placeholder/ModulePlaceholderPage.tsx'
import { SettingsPage } from '../features/settings/SettingsPage.tsx'
import { TeamPage } from '../features/team/TeamPage.tsx'
import { allModules } from './navigation.ts'
import { NotFoundPage } from './pages/NotFoundPage.tsx'
import { RouteErrorPage } from './pages/RouteErrorPage.tsx'
import { AppShell } from './shell/AppShell.tsx'

export const routes: RouteObject[] = [
  // Public pages (own layout, no app shell).
  { path: 'sign-in', element: <SignInPage />, errorElement: <RouteErrorPage /> },
  { path: 'sign-up', element: <SignUpPage />, errorElement: <RouteErrorPage /> },
  { path: 'verify-email', element: <VerifyEmailPage />, errorElement: <RouteErrorPage /> },
  { path: 'forgot-password', element: <ForgotPasswordPage />, errorElement: <RouteErrorPage /> },
  { path: 'reset-password', element: <ResetPasswordPage />, errorElement: <RouteErrorPage /> },
  {
    path: 'invitations/accept',
    element: <AcceptInvitationPage />,
    errorElement: <RouteErrorPage />,
  },
  // Consent screen of the development-only AutoCanvas Test Network (not a real provider).
  {
    path: 'dev/test-network/consent',
    element: <TestNetworkConsentPage />,
    errorElement: <RouteErrorPage />,
  },

  // Isolated Platform Operator Master Control Panel (own layout, stealth 404 for non-operators, mandatory 2FA).
  {
    path: 'admin',
    element: (
      <RequireAuth>
        <AdminPage />
      </RequireAuth>
    ),
    errorElement: <RouteErrorPage />,
  },

  // Everything else requires a signed-in user and an active workspace.
  {
    element: (
      <RequireAuth>
        <AppShell />
      </RequireAuth>
    ),
    errorElement: <RouteErrorPage />,
    children: [
      {
        errorElement: <RouteErrorPage />,
        children: [
          { index: true, element: <LandingRedirect /> },
          { path: 'home', element: <HomePage /> },
          { path: 'team', element: <TeamPage /> },
          { path: 'brands', element: <BrandsPage /> },
          { path: 'brands/:brandId', element: <BrandDetailPage /> },
          { path: 'library', element: <LibraryPage /> },
          { path: 'content/new', element: <ComposerPage /> },
          { path: 'content/:contentId', element: <ComposerPage /> },
          { path: 'calendar', element: <CalendarPage /> },
          { path: 'social-hub', element: <SocialHubPage /> },
          { path: 'discover', element: <DiscoverPage /> },
          { path: 'ai-studio', element: <AiStudioPage /> },
          { path: 'inbox', element: <InboxPage /> },
          { path: 'analytics', element: <AnalyticsPage /> },
          { path: 'automation', element: <AutomationPage /> },
          { path: 'billing', element: <BillingPage /> },
          { path: 'billing/checkout/:sessionId', element: <SimulatedCheckoutPage /> },
          { path: 'clients', element: <AgencyPage /> },
          { path: 'ugc-studio', element: <UgcStudioPage /> },
          { path: 'whatsapp', element: <WhatsAppPage /> },
          { path: 'websites', element: <WebsitesPage /> },
          { path: 'local-presence', element: <LocalPresencePage /> },
          { path: 'reviews', element: <ReviewsPage /> },
          { path: 'growth', element: <GrowthPage /> },
          { path: 'crm', element: <CrmPage /> },
          { path: 'advertising', element: <AdvertisingPage /> },
          { path: 'advertising/builder', element: <UnifiedBuilderPage /> },
          { path: 'advertising/creatives', element: <CreativeStudioPage /> },
          { path: 'advertising/audiences', element: <AudiencesPage /> },
          { path: 'advertising/tracking', element: <ConversionTrackingPage /> },
          { path: 'advertising/leads', element: <AdLeadsPage /> },
          { path: 'advertising/automation', element: <AutomationRulesPage /> },
          { path: 'advertising/meta', element: <PlatformWorkspacePage provider="meta" /> },
          { path: 'advertising/google', element: <PlatformWorkspacePage provider="google" /> },
          { path: 'advertising/tiktok', element: <PlatformWorkspacePage provider="tiktok" /> },
          { path: 'advertising/linkedin', element: <PlatformWorkspacePage provider="linkedin" /> },
          { path: 'websites/:projectId', element: <SitePage /> },
          { path: 'ugc-studio/campaigns/:campaignId', element: <CampaignPage /> },
          { path: 'ugc-studio/deliverables/:deliverableId', element: <DeliverablePage /> },
          { path: 'automation/new', element: <WorkflowEditorPage /> },
          { path: 'automation/:workflowId', element: <WorkflowEditorPage /> },
          { path: 'notifications', element: <NotificationsPage /> },
          { path: 'settings', element: <SettingsPage /> },
          ...allModules
            .filter((module) => module.plannedStage !== null)
            .map((module) => ({
              path: module.path.slice(1),
              element: <ModulePlaceholderPage module={module} />,
            })),
          { path: '*', element: <NotFoundPage /> },
        ],
      },
    ],
  },
]
