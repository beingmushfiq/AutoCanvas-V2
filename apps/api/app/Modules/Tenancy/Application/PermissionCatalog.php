<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Application;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The stable permission registry and system role definitions (docs/DATA_MODEL.md §2).
 *
 * Permission keys are an API contract: add new keys freely, never rename or reuse one.
 * sync() is idempotent and runs from the tenancy migration; run `php artisan
 * autocanvas:sync-permissions` after adding keys or changing role grants.
 */
final class PermissionCatalog
{
    /** @var array<string, string> key => description */
    public const PERMISSIONS = [
        'workspace.view' => 'View the workspace and its members',
        'workspace.manage' => 'Change workspace settings',
        'brand.view' => 'View brands',
        'brand.manage' => 'Create and edit brands',
        'content.create' => 'Create content',
        'content.edit' => 'Edit content',
        'content.delete' => 'Delete content',
        'content.approve' => 'Approve content',
        'content.publish' => 'Schedule and publish content',
        'connection.manage' => 'Connect and disconnect social and service accounts',
        'inbox.moderate' => 'Reply to and moderate conversations',
        'inbox.draft_reply' => 'Draft replies for moderator approval in the inbox',
        'analytics.view' => 'View analytics',
        'analytics.export' => 'Export analytics and reports',
        'automation.manage' => 'Create and change automations',
        'billing.manage' => 'Manage subscription and billing',
        'team.manage' => 'Invite members and change their roles',
        'audit.view' => 'View the audit log',
        'ugc.manage' => 'Run UGC campaigns: creators, briefs, rights, reviews and payments',
        'ugc.submit' => 'Take part in UGC campaigns as an invited creator',
        'whatsapp.manage' => 'Manage WhatsApp templates, flows and campaigns',
        'website.edit' => 'Edit websites: briefs, pages, themes, SEO and forms',
        'website.publish' => 'Approve website pages, read form submissions, connect domains and publish or roll back sites',
        'location.manage' => 'Manage Google Business Profile locations and profile changes',
        'review.reply' => 'Approve and send public replies to customer reviews',
        'growth.manage' => 'Plan cross-service growth campaigns',
        'privacy.export' => 'Export personal data held for the workspace',
        'privacy.delete' => 'Erase individual personal-data records',
        'crm.view' => 'View CRM contacts, companies, pipelines, deals and timelines',
        'crm.manage' => 'Create, edit, merge and delete CRM records',
        'crm.export' => 'Export CRM contacts as CSV',
        'ads.view' => 'View advertising overview, providers and audit history',
        'ads.accounts.view' => 'View connected advertiser accounts and capabilities',
        'ads.accounts.connect' => 'Initiate advertiser account connections',
        'ads.accounts.disconnect' => 'Disconnect advertiser accounts',
        'ads.accounts.manage' => 'Manage advertiser account metadata and brand assignments',
        'ads.campaigns.view' => 'View advertising campaigns',
        'ads.campaigns.create' => 'Create advertising campaign drafts',
        'ads.campaigns.edit' => 'Edit advertising campaign drafts',
        'ads.campaigns.publish' => 'Publish advertising campaigns to external providers',
        'ads.campaigns.pause' => 'Pause and resume advertising campaigns',
        'ads.campaigns.archive' => 'Archive advertising campaigns',
        'ads.campaigns.delete' => 'Delete advertising campaign drafts',
        'ads.adgroups.manage' => 'Manage ad sets, ad groups and campaign groups',
        'ads.creatives.manage' => 'Manage advertising creatives and variants',
        'ads.audiences.view' => 'View advertising audiences',
        'ads.audiences.manage' => 'Create, edit and sync advertising audiences',
        'ads.budgets.view' => 'View advertising budgets and financial guardrails',
        'ads.budgets.manage' => 'Configure advertising budgets and financial guardrails',
        'ads.budgets.approve' => 'Approve advertising budgets and increases',
        'ads.conversions.view' => 'View conversion tracking setup and diagnostics',
        'ads.conversions.manage' => 'Manage conversion tracking pixels, tags and events',
        'ads.leads.view' => 'View advertising leads',
        'ads.leads.manage' => 'Manage, assign and update advertising leads',
        'ads.reports.view' => 'View advertising performance reports and FX rates',
        'ads.reports.export' => 'Export advertising reports',
        'ads.experiments.manage' => 'Create and manage advertising experiments',
        'ads.automation.view' => 'View automated advertising rules',
        'ads.automation.manage' => 'Create and manage automated advertising rules',
        'ads.optimization.view' => 'View AI advertising recommendations',
        'ads.optimization.approve' => 'Approve AI advertising optimization proposals',
        'ads.optimization.execute' => 'Execute pre-authorized AI advertising optimizations',
        'ads.approvals.manage' => 'Manage advertising approval workflows and decisions',
    ];

    public const OWNER = 'owner';

    public const ADMIN = 'admin';

    /**
     * System roles, most privileged first. '*' grants every permission.
     *
     * @var array<string, array{name: string, description: string, rank: int, permissions: list<string>}>
     */
    public const SYSTEM_ROLES = [
        self::OWNER => [
            'name' => 'Owner',
            'description' => 'Full control, including billing and ownership.',
            'rank' => 100,
            'permissions' => ['*'],
        ],
        self::ADMIN => [
            'name' => 'Admin',
            'description' => 'Manages the workspace, team, connections and automations. No billing.',
            'rank' => 80,
            'permissions' => [
                'workspace.view', 'workspace.manage', 'brand.view', 'brand.manage',
                'content.create', 'content.edit', 'content.delete', 'content.approve', 'content.publish',
                'connection.manage', 'inbox.moderate', 'inbox.draft_reply', 'analytics.view', 'analytics.export',
                'automation.manage', 'team.manage', 'audit.view', 'ugc.manage', 'whatsapp.manage', 'website.edit', 'website.publish', 'location.manage', 'review.reply', 'growth.manage',
                'privacy.export', 'privacy.delete',
                'crm.view', 'crm.manage', 'crm.export',
                'ads.view', 'ads.accounts.view', 'ads.accounts.connect', 'ads.accounts.disconnect', 'ads.accounts.manage',
                'ads.campaigns.view', 'ads.campaigns.create', 'ads.campaigns.edit', 'ads.campaigns.publish', 'ads.campaigns.pause', 'ads.campaigns.archive', 'ads.campaigns.delete',
                'ads.adgroups.manage', 'ads.creatives.manage', 'ads.audiences.view', 'ads.audiences.manage',
                'ads.budgets.view', 'ads.budgets.manage', 'ads.budgets.approve',
                'ads.conversions.view', 'ads.conversions.manage', 'ads.leads.view', 'ads.leads.manage',
                'ads.reports.view', 'ads.reports.export', 'ads.experiments.manage',
                'ads.automation.view', 'ads.automation.manage',
                'ads.optimization.view', 'ads.optimization.approve', 'ads.optimization.execute', 'ads.approvals.manage',
            ],
        ],
        'editor' => [
            'name' => 'Editor',
            'description' => 'Creates, approves and publishes content; manages brands and the inbox.',
            'rank' => 60,
            'permissions' => [
                'workspace.view', 'brand.view', 'brand.manage',
                'content.create', 'content.edit', 'content.delete', 'content.approve', 'content.publish',
                'inbox.moderate', 'inbox.draft_reply', 'analytics.view', 'analytics.export', 'ugc.manage', 'whatsapp.manage', 'website.edit', 'website.publish', 'location.manage', 'review.reply', 'growth.manage',
                'crm.view', 'crm.manage', 'crm.export',
                'ads.view', 'ads.accounts.view', 'ads.campaigns.view', 'ads.campaigns.create', 'ads.campaigns.edit', 'ads.campaigns.pause',
                'ads.adgroups.manage', 'ads.creatives.manage', 'ads.audiences.view', 'ads.audiences.manage',
                'ads.budgets.view', 'ads.conversions.view', 'ads.leads.view', 'ads.leads.manage',
                'ads.reports.view', 'ads.reports.export', 'ads.experiments.manage', 'ads.automation.view', 'ads.optimization.view',
            ],
        ],
        'contributor' => [
            'name' => 'Contributor',
            'description' => 'Drafts and edits content for review.',
            'rank' => 40,
            'permissions' => ['workspace.view', 'brand.view', 'content.create', 'content.edit', 'inbox.draft_reply', 'analytics.view', 'website.edit', 'crm.view', 'ads.view', 'ads.campaigns.view', 'ads.creatives.manage', 'ads.reports.view'],
        ],
        'viewer' => [
            'name' => 'Viewer',
            'description' => 'Read-only access.',
            'rank' => 20,
            'permissions' => ['workspace.view', 'brand.view', 'analytics.view', 'crm.view', 'ads.view', 'ads.reports.view'],
        ],
        'creator' => [
            'name' => 'Creator',
            'description' => 'An invited creator: sees only the UGC campaigns they are part of.',
            'rank' => 10,
            'permissions' => ['ugc.submit'],
        ],
    ];

    /** Roles whose holders must use two-factor authentication in organization workspaces. */
    public const PRIVILEGED_ROLES = [self::OWNER, self::ADMIN];

    /** @return list<string> */
    public static function permissionsFor(string $roleKey): array
    {
        $granted = self::SYSTEM_ROLES[$roleKey]['permissions'] ?? [];

        return $granted === ['*'] ? array_keys(self::PERMISSIONS) : $granted;
    }

    public static function sync(): void
    {
        DB::transaction(function (): void {
            foreach (self::PERMISSIONS as $key => $description) {
                DB::table('permissions')->updateOrInsert(['key' => $key], ['description' => $description]);
            }
            /** @var array<string, int> $permissionIds */
            $permissionIds = DB::table('permissions')->pluck('id', 'key')->all();

            foreach (self::SYSTEM_ROLES as $key => $role) {
                $existing = DB::table('roles')->whereNull('workspace_id')->where('key', $key)->value('id');
                $roleId = is_string($existing) ? $existing : (string) Str::uuid7();
                $now = now();

                DB::table('roles')->updateOrInsert(
                    ['id' => $roleId],
                    [
                        'workspace_id' => null,
                        'key' => $key,
                        'name' => $role['name'],
                        'description' => $role['description'],
                        'is_system' => true,
                        'rank' => $role['rank'],
                        'updated_at' => $now,
                        'created_at' => $now,
                    ],
                );

                DB::table('role_permissions')->where('role_id', $roleId)->delete();
                DB::table('role_permissions')->insert(array_map(
                    fn (string $permission): array => ['role_id' => $roleId, 'permission_id' => $permissionIds[$permission]],
                    self::permissionsFor($key),
                ));
            }
        });
    }
}
