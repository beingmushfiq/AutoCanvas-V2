import { useMutation, useQueryClient } from '@tanstack/react-query'
import { MoreHorizontal, ShieldCheck, UserPlus, Users } from 'lucide-react'
import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { translateOr } from '../../i18n/dynamic.ts'
import { useNavigate } from 'react-router'
import { PageHeader } from '../../app/pages/PageHeader.tsx'
import { EmptyState } from '../../components/states/EmptyState.tsx'
import { ErrorState } from '../../components/states/ErrorState.tsx'
import { LoadingState } from '../../components/states/LoadingState.tsx'
import { Button } from '../../components/ui/Button.tsx'
import { Card } from '../../components/ui/Card.tsx'
import { Dialog } from '../../components/ui/Dialog.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { IconButton } from '../../components/ui/IconButton.tsx'
import { Menu } from '../../components/ui/Menu.tsx'
import { api, ApiError, unwrap } from '../../lib/api.ts'
import { useDocumentTitle } from '../../lib/hooks/useDocumentTitle.ts'
import { meQueryKey } from '../auth/session.ts'
import { useWorkspace, workspacesQueryKey } from '../workspaces/workspaceStore.ts'
import { ChangeRoleDialog } from './ChangeRoleDialog.tsx'
import { CustomRolesCard } from './CustomRolesCard.tsx'
import { InviteMemberDialog } from './InviteMemberDialog.tsx'
import { TasksCard } from './TasksCard.tsx'
import { teamKeys, useInvitations, useMembers, useRoles, type Member } from './teamApi.ts'

export function TeamPage() {
  const { t, i18n } = useTranslation()
  useDocumentTitle(t('nav.modules.team.label'))
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const { active, can } = useWorkspace()
  const canManage = can('team.manage')
  const members = useMembers(active.id)
  const invitations = useInvitations(active.id, canManage)
  const roles = useRoles(active.id)
  const [inviting, setInviting] = useState(false)
  const [editing, setEditing] = useState<Member | null>(null)
  const [removing, setRemoving] = useState<Member | null>(null)
  const isOwner = active.membership.role_keys.includes('owner')
  const date = (iso: string) =>
    new Date(iso).toLocaleDateString(i18n.language, { dateStyle: 'medium' })

  const remove = useMutation({
    mutationFn: async (member: Member) =>
      unwrap(
        await api.DELETE('/workspaces/{workspaceId}/members/{memberId}', {
          params: { path: { workspaceId: active.id, memberId: member.id } },
        }),
      ),
    onSuccess: async (_, member) => {
      setRemoving(null)
      if (member.is_current_user) {
        // Left the workspace: refresh the list and fall back to another workspace.
        await Promise.all([
          queryClient.invalidateQueries({ queryKey: workspacesQueryKey }),
          queryClient.invalidateQueries({ queryKey: meQueryKey }),
        ])
        await navigate('/home')
      } else {
        await queryClient.invalidateQueries({ queryKey: teamKeys.members(active.id) })
      }
    },
  })

  const revoke = useMutation({
    mutationFn: async (invitationId: string) =>
      unwrap(
        await api.DELETE('/workspaces/{workspaceId}/invitations/{invitationId}', {
          params: { path: { workspaceId: active.id, invitationId } },
        }),
      ),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: teamKeys.invitations(active.id) }),
  })

  const roleName = (key: string) => translateOr(`roles.${key}`, key)
  const canActOn = (m: Member) =>
    !m.is_current_user && canManage && (isOwner || !m.role_keys.includes('owner'))

  return (
    <div className="mx-auto w-full max-w-6xl px-4 py-6 md:px-8 md:py-8">
      <PageHeader
        title={t('nav.modules.team.label')}
        description={t('team.description', { workspace: active.name })}
        actions={
          canManage ? (
            <Button
              variant="primary"
              icon={<UserPlus aria-hidden className="size-4" />}
              onClick={() => setInviting(true)}
            >
              {t('team.invite.button')}
            </Button>
          ) : undefined
        }
      />

      <div className="flex flex-col gap-5">
        <Card title={t('team.members')}>
          {members.isPending && <LoadingState />}
          {members.isError && (
            <ErrorState
              requestId={members.error instanceof ApiError ? members.error.requestId : undefined}
              onRetry={() => void members.refetch()}
            />
          )}
          {members.isSuccess && (
            <div className="-mx-5 overflow-x-auto">
              <table className="w-full min-w-[36rem] text-sm">
                <thead>
                  <tr className="border-b border-border text-start text-xs text-fg-muted">
                    <th scope="col" className="px-5 py-2 text-start font-medium">
                      {t('team.columns.member')}
                    </th>
                    <th scope="col" className="px-3 py-2 text-start font-medium">
                      {t('team.role')}
                    </th>
                    <th scope="col" className="px-3 py-2 text-start font-medium">
                      {t('team.columns.security')}
                    </th>
                    <th scope="col" className="px-3 py-2 text-start font-medium">
                      {t('team.columns.joined')}
                    </th>
                    <th scope="col" className="px-5 py-2">
                      <span className="sr-only">{t('team.columns.actions')}</span>
                    </th>
                  </tr>
                </thead>
                <tbody>
                  {members.data.map((m) => (
                    <tr key={m.id} className="border-b border-border last:border-0">
                      <td className="px-5 py-3">
                        <div className="font-medium text-fg">
                          {m.user.name}{' '}
                          {m.is_current_user && (
                            <span className="font-normal text-fg-muted">({t('team.you')})</span>
                          )}
                        </div>
                        <div className="text-xs text-fg-muted">{m.user.email}</div>
                      </td>
                      <td className="px-3 py-3">{m.role_keys.map(roleName).join(', ')}</td>
                      <td className="px-3 py-3">
                        {m.user.two_factor_enabled ? (
                          <span className="inline-flex items-center gap-1 text-success">
                            <ShieldCheck aria-hidden className="size-4" />
                            {t('team.twoFactorOn')}
                          </span>
                        ) : (
                          <span className="text-fg-muted">{t('team.twoFactorOff')}</span>
                        )}
                      </td>
                      <td className="px-3 py-3 text-fg-muted">{date(m.joined_at)}</td>
                      <td className="px-5 py-3 text-end">
                        {canActOn(m) && (
                          <Menu
                            label={t('team.actionsFor', { name: m.user.name })}
                            trigger={
                              <IconButton
                                size="sm"
                                label={t('team.actionsFor', { name: m.user.name })}
                                icon={<MoreHorizontal aria-hidden className="size-4" />}
                              />
                            }
                            items={[
                              {
                                id: 'role',
                                label: t('team.changeRole.menu'),
                                onSelect: () => setEditing(m),
                              },
                              {
                                id: 'remove',
                                label: t('team.remove.menu'),
                                danger: true,
                                onSelect: () => setRemoving(m),
                              },
                            ]}
                          />
                        )}
                        {m.is_current_user && (
                          <Button size="sm" variant="ghost" onClick={() => setRemoving(m)}>
                            {t('team.leave.button')}
                          </Button>
                        )}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </Card>

        {canManage && (
          <Card title={t('team.pending')}>
            {invitations.isPending && <LoadingState rows={2} />}
            {invitations.isSuccess && invitations.data.length === 0 && (
              <EmptyState
                headingLevel={3}
                icon={Users}
                title={t('team.noPendingTitle')}
                body={t('team.noPendingBody')}
              />
            )}
            {invitations.isSuccess && invitations.data.length > 0 && (
              <ul className="flex flex-col divide-y divide-border">
                {invitations.data.map((inv) => (
                  <li
                    key={inv.id}
                    className="flex flex-wrap items-center justify-between gap-3 py-3"
                  >
                    <div>
                      <div className="font-medium text-fg">{inv.email}</div>
                      <div className="text-xs text-fg-muted">
                        {t('team.invitedAs', {
                          role: roleName(inv.role_key),
                          by: inv.invited_by ?? '—',
                          date: date(inv.expires_at),
                        })}
                      </div>
                    </div>
                    <Button
                      size="sm"
                      variant="ghost"
                      loading={revoke.isPending && revoke.variables === inv.id}
                      onClick={() => revoke.mutate(inv.id)}
                    >
                      {t('team.revoke')}
                    </Button>
                  </li>
                ))}
              </ul>
            )}
          </Card>
        )}
        {roles.isSuccess && <CustomRolesCard roles={roles.data} canManage={canManage} />}
        {members.isSuccess && <TasksCard members={members.data} />}
      </div>

      {roles.isSuccess && (
        <InviteMemberDialog open={inviting} onOpenChange={setInviting} roles={roles.data} />
      )}
      {roles.isSuccess && (
        <ChangeRoleDialog
          member={editing}
          roles={roles.data}
          onOpenChange={(open) => !open && setEditing(null)}
        />
      )}
      <Dialog
        open={removing !== null}
        onOpenChange={(open) => {
          if (!open) {
            setRemoving(null)
            remove.reset()
          }
        }}
        title={
          removing?.is_current_user
            ? t('team.leave.title', { workspace: active.name })
            : t('team.remove.title', { name: removing?.user.name ?? '' })
        }
        description={removing?.is_current_user ? t('team.leave.body') : t('team.remove.body')}
        footer={
          <>
            <Button variant="ghost" onClick={() => setRemoving(null)}>
              {t('common.cancel')}
            </Button>
            <Button
              variant="danger"
              loading={remove.isPending}
              onClick={() => removing && remove.mutate(removing)}
            >
              {removing?.is_current_user ? t('team.leave.confirm') : t('team.remove.confirm')}
            </Button>
          </>
        }
      >
        <FormAlert error={remove.error} />
      </Dialog>
    </div>
  )
}
