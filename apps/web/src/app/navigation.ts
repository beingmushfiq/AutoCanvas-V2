import {
  Rocket,
  Building2,
  CalendarDays,
  ChartColumn,
  Clapperboard,
  Compass,
  CreditCard,
  Globe,
  House,
  Inbox,
  Library,
  MapPin,
  Megaphone,
  MessageCircle,
  Newspaper,
  Palette,
  Settings,
  Sparkles,
  Star,
  Users,
  Workflow,
  type LucideIcon,
} from 'lucide-react'

export type ModuleId =
  | 'home'
  | 'socialHub'
  | 'discover'
  | 'brands'
  | 'aiStudio'
  | 'ugcStudio'
  | 'library'
  | 'calendar'
  | 'inbox'
  | 'whatsapp'
  | 'localPresence'
  | 'reviews'
  | 'websites'
  | 'growthHub'
  | 'crm'
  | 'analytics'
  | 'automation'
  | 'advertising'
  | 'team'
  | 'clients'
  | 'billing'
  | 'settings'

export interface AppModule {
  id: ModuleId
  path: string
  icon: LucideIcon
  /** Delivery stage from docs/DEVELOPMENT_PLAN.md; null = built, 'later' = not yet scheduled. */
  plannedStage: number | 'later' | null
}

export type NavGroupId = 'discover' | 'create' | 'publish' | 'growth' | 'admin'

export interface NavGroup {
  id: NavGroupId
  modules: AppModule[]
}

/** The modules in Design.md §3 plus the Growth hub (D-164), grouped for the sidebar. */
export const navGroups: NavGroup[] = [
  {
    id: 'discover',
    modules: [
      { id: 'home', path: '/home', icon: House, plannedStage: null },
      { id: 'socialHub', path: '/social-hub', icon: Newspaper, plannedStage: null },
      { id: 'discover', path: '/discover', icon: Compass, plannedStage: null },
    ],
  },
  {
    id: 'create',
    modules: [
      { id: 'brands', path: '/brands', icon: Palette, plannedStage: null },
      { id: 'aiStudio', path: '/ai-studio', icon: Sparkles, plannedStage: null },
      { id: 'ugcStudio', path: '/ugc-studio', icon: Clapperboard, plannedStage: null },
      { id: 'library', path: '/library', icon: Library, plannedStage: null },
    ],
  },
  {
    id: 'publish',
    modules: [
      { id: 'calendar', path: '/calendar', icon: CalendarDays, plannedStage: null },
      { id: 'inbox', path: '/inbox', icon: Inbox, plannedStage: null },
      { id: 'whatsapp', path: '/whatsapp', icon: MessageCircle, plannedStage: null },
      { id: 'localPresence', path: '/local-presence', icon: MapPin, plannedStage: null },
      { id: 'reviews', path: '/reviews', icon: Star, plannedStage: null },
    ],
  },
  {
    id: 'growth',
    modules: [
      { id: 'growthHub', path: '/growth', icon: Rocket, plannedStage: null },
      { id: 'crm', path: '/crm', icon: Users, plannedStage: null },
      { id: 'websites', path: '/websites', icon: Globe, plannedStage: null },
      { id: 'analytics', path: '/analytics', icon: ChartColumn, plannedStage: null },
      { id: 'automation', path: '/automation', icon: Workflow, plannedStage: null },
      { id: 'advertising', path: '/advertising', icon: Megaphone, plannedStage: 'later' },
    ],
  },
  {
    id: 'admin',
    modules: [
      { id: 'team', path: '/team', icon: Users, plannedStage: null },
      { id: 'clients', path: '/clients', icon: Building2, plannedStage: null },
      { id: 'billing', path: '/billing', icon: CreditCard, plannedStage: null },
      { id: 'settings', path: '/settings', icon: Settings, plannedStage: null },
    ],
  },
]

export const allModules: AppModule[] = navGroups.flatMap((group) => group.modules)

/** Design.md / D-011: the feed is the default landing experience. */
export const DEFAULT_LANDING_PATH = '/social-hub'
