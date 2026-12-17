import type { AppModule } from './navigation.ts'
import type { Workspace } from '../features/workspaces/workspaceStore.ts'

/**
 * Which modules a person sees in this workspace. Invited creators (who can't view the workspace
 * itself) see only UGC Studio and their settings; flagged services appear only when switched on.
 */
export function isModuleVisible(
  module: AppModule,
  workspace: Workspace,
  can: (permission: string) => boolean,
): boolean {
  if (!can('workspace.view')) return module.id === 'ugcStudio' || module.id === 'settings'
  if (module.id === 'ugcStudio')
    return workspace.features.includes('ugc') && (can('ugc.manage') || can('ugc.submit'))
  if (module.id === 'growthHub') return workspace.features.includes('growth')
  if (module.id === 'localPresence' || module.id === 'reviews')
    return (
      workspace.features.includes('gbp') &&
      (can('inbox.moderate') || can('location.manage') || can('review.reply'))
    )
  if (module.id === 'websites')
    return workspace.features.includes('website') && (can('website.edit') || can('website.publish'))
  if (module.id === 'whatsapp')
    return (
      workspace.features.includes('whatsapp') && (can('inbox.moderate') || can('whatsapp.manage'))
    )
  return true
}

/** Where the app opens: the feed, or UGC Studio for creators. */
export function landingPath(can: (permission: string) => boolean, fallback: string): string {
  return can('workspace.view') ? fallback : '/ugc-studio'
}
