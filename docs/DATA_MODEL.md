# Data Model & Persistence Specification

## 1. Modeling rules

- Use UUIDv7 or ULID public IDs and database foreign keys.
- Store timestamps in UTC; render in user/brand timezone.
- Store money in integer minor units plus ISO currency code. Never use floating point for balances.
- Store provider payloads as JSON only when retention is permitted and useful; redact tokens and unnecessary personal data.
- Every tenant-owned row has `workspace_id`, directly or through a strongly enforced parent. Prefer direct workspace scoping for frequently queried records.
- Add `created_at`, `updated_at` and, where relevant, `deleted_at`, `created_by`, `updated_by`.
- Soft deletion is selective; define hard-delete and anonymization flows.
- Never rely on ID obscurity as access control.

## 2. Identity, organization and workspace

| Entity / table | Key fields | Notes |
|---|---|---|
| `users` | id, name, email, password_hash, locale, timezone, status, email_verified_at | global identity |
| `user_preferences` | user_id, theme_mode, default_landing, notification_preferences | user-level preferences |
| `organizations` | id, name, slug, billing_account_id, status | customer/legal boundary |
| `workspaces` | id, organization_id nullable, owner_user_id nullable, name, slug, timezone, locale, currency, status | personal or organization workspace |
| `workspace_memberships` | workspace_id, user_id, status, joined_at | unique workspace/user |
| `roles` | id, workspace_id nullable, name, description, is_system | system or custom role |
| `permissions` | id, key, description | stable permission registry |
| `role_permissions` | role_id, permission_id | many-to-many |
| `membership_roles` | membership_id, role_id | composable roles |
| `invitations` | workspace_id, email, invited_by, token_hash, expires_at, accepted_at | hash invite tokens |
| `audit_events` | workspace_id nullable, actor_id, action, subject_type/id, request_id, ip_hash, metadata_redacted, occurred_at | append-only where possible |

Suggested permission keys: `workspace.view`, `workspace.manage`, `brand.view`, `brand.manage`, `content.create`, `content.edit`, `content.delete`, `content.approve`, `content.publish`, `connection.manage`, `inbox.moderate`, `analytics.view`, `analytics.export`, `automation.manage`, `billing.manage`, `team.manage`, `audit.view`.

## 3. Brands and knowledge

| Entity | Key fields | Purpose |
|---|---|---|
| `brands` | workspace_id, name, slug, description, website_url, category, primary_locale, timezone, status | managed identity |
| `brand_profiles` | brand_id, version, positioning, mission, goals, audience_summary, approved_at, status | versioned profile |
| `brand_voice_profiles` | brand_id, version, tone_rules, preferred_terms, prohibited_terms, examples, language_rules | voice |
| `brand_audiences` | brand_id, name, segment, needs, interests, constraints | audience segments |
| `brand_content_pillars` | brand_id, name, description, priority, enabled | editorial pillars |
| `brand_personas` | brand_id, name, platform, persona_rules | channel-specific persona |
| `brand_products` | brand_id, name, description, claims, links, metadata | products/services for content grounding |
| `brand_assets` | brand_id, media_asset_id, asset_role, usage_rules | logo, fonts, colors, guidelines |
| `brand_knowledge_sources` | brand_id, source_type, url, file_asset_id, status, last_ingested_at, trust_level | approved knowledge sources |
| `brand_rules` | brand_id, rule_type, rule_text, severity, enabled | no-go topics, compliance and factual constraints |
| `brand_competitors` | brand_id, source_reference, label, monitoring_status | competitor sources |

Brand changes create a new profile version. AI jobs reference a specific approved version so later edits do not silently alter running generation.

## 4. Social connections and capability registry

| Entity | Key fields | Notes |
|---|---|---|
| `social_providers` | key, display_name, docs_url, status | provider catalog |
| `social_connections` | workspace_id, provider_key, connected_by, provider_subject_id, status, scopes, expires_at, refresh_at, last_validated_at | OAuth authorization |
| `social_account_refs` | workspace_id, brand_id, connection_id, provider_account_id, account_type, display_name, username, avatar_asset_id, status | account/page/channel attached to brand |
| `oauth_credentials` | connection_id, encrypted_access_token, encrypted_refresh_token, key_version, token_expires_at | KMS/envelope-encrypted secret |
| `account_capabilities` | social_account_ref_id, capability_key, availability, restrictions, scope_evidence, checked_at, expires_at | account-level capability |
| `provider_webhooks` | provider_key, external_event_id, received_at, verified_at, processed_at, payload_redacted | webhook dedupe/audit |
| `sync_cursors` | source_id, stream_key, cursor, last_synced_at, next_sync_at | incremental sync |

Capability registry is authoritative for action availability. Refresh after reauthorization, scope changes, connector updates and provider errors.

## 5. Discovery and feed

| Entity | Key fields | Notes |
|---|---|---|
| `discovery_sources` | workspace_id nullable, provider_key, source_type, query_config, status, consent/terms_ref | account, keyword, creator or licensed source |
| `feed_items` | provider_key, external_id, canonical_url, author_ref, source_type, content_type, text_excerpt, media_refs, published_at, collected_at, language, public_metadata | normalized source item; respect terms |
| `feed_item_metrics` | feed_item_id, metric_key, metric_value, captured_at, definition_version | metric snapshots |
| `workspace_feed_items` | workspace_id, feed_item_id, relevance_state, ranking_features_version, saved_state, seen_at | tenant relationship/personalization |
| `feed_feedback` | workspace_id, user_id, feed_item_id, feedback_type, created_at | hide/not relevant/more like this |
| `feed_explanations` | workspace_id, feed_item_id, explanation_version, evidence_refs, rendered_reason, generated_at | optional explanation |
| `saved_sources` | workspace_id, source_type, external_ref, label, config | user-selected creators/topics/URLs |

Global item deduplication must not leak tenant information. Tenant-specific ranking, notes and saved state remain tenant-scoped.

## 6. Content, campaigns and media

| Entity | Key fields | Notes |
|---|---|---|
| `content_items` | workspace_id, brand_id, campaign_id nullable, content_type, title, objective, status, owner_id | editorial parent |
| `content_briefs` | content_item_id, brief_json, source_feed_item_ids, research_refs, approved_at | brief and attribution |
| `content_versions` | content_item_id, version_number, created_by, body_json, brand_profile_version, change_summary, checksum | immutable snapshot |
| `content_variants` | content_version_id, social_account_ref_id nullable, provider_key, copy, metadata_json, validation_state | destination-specific adaptation |
| `content_approvals` | content_version_id, reviewer_id, status, comment, decided_at | approval binds to version |
| `campaigns` | workspace_id, brand_id, name, objective, start_at, end_at, status, budget_minor nullable, currency nullable | campaign grouping |
| `campaign_content` | campaign_id, content_item_id | many-to-many |
| `media_assets` | workspace_id, owner_id, storage_key, mime_type, size_bytes, width, height, duration_ms, checksum, alt_text, rights_status, status | asset metadata |
| `media_renditions` | media_asset_id, rendition_type, storage_key, dimensions, codec, status | thumbnail/crop/transcode |
| `content_media` | content_version_id, media_asset_id, role, sort_order | version-to-asset relation |
| `templates` | workspace_id nullable, template_type, name, definition_json, visibility, version | global or private template |

A material edit creates a new content version. Approval binds to a specific version. If an approved version changes, approval is invalidated or re-requested according to workspace policy.

## 7. Publishing

| Entity | Key fields | Notes |
|---|---|---|
| `publishing_destinations` | content_version_id, social_account_ref_id, scheduled_at, timezone, status, provider_post_id nullable | one target/account |
| `publishing_attempts` | destination_id, attempt_number, idempotency_key, started_at, finished_at, outcome, provider_request_id, error_code, error_summary | attempt history |
| `external_posts` | destination_id, provider_post_id, canonical_url, published_at, reconciliation_state | provider result |
| `publish_locks` | destination_id, lock_token, locked_until | prevent concurrent dispatch |
| `outbox_events` | aggregate_type/id, event_type, payload_ref, occurred_at, published_at, attempts | transactional outbox |

One item sent to five accounts produces five destination records and five independent outcomes. Avoid a global “published” status until all destinations are reconciled.

## 8. Other bounded contexts

| Context | Entities |
|---|---|
| Inbox | `inbox_conversations`, `inbox_messages`, `inbox_participants`, `conversation_assignments`, `saved_replies`, `moderation_actions` |
| Analytics | `metric_definitions`, `metric_observations`, `account_metric_snapshots`, `content_metric_snapshots`, `analytics_reports`, `report_exports` |
| Automation | `automation_workflows`, `automation_versions`, `automation_triggers`, `automation_runs`, `automation_run_steps`, `automation_policies`, `approval_tasks`, `automation_schedules` |
| AI | `ai_providers`, `ai_provider_connections`, `ai_model_catalog`, `ai_generation_jobs`, `ai_generation_outputs`, `ai_prompt_templates`, `ai_usage_ledger` |
| Billing | `plans`, `entitlements`, `subscriptions`, `billing_customers`, `usage_reservations`, `usage_ledger`, `invoices`, `payment_events` |
| Notifications | `notifications`, `notification_deliveries`, `webhook_subscriptions` |

## 9. Relationship overview

```mermaid
erDiagram
  USER ||--o{ WORKSPACE_MEMBERSHIP : joins
  WORKSPACE ||--o{ WORKSPACE_MEMBERSHIP : has
  ORGANIZATION o|--o{ WORKSPACE : contains
  WORKSPACE ||--o{ BRAND : owns
  BRAND ||--o{ SOCIAL_ACCOUNT_REF : connects
  SOCIAL_CONNECTION ||--o{ SOCIAL_ACCOUNT_REF : exposes
  SOCIAL_ACCOUNT_REF ||--o{ ACCOUNT_CAPABILITY : grants
  BRAND ||--o{ CONTENT_ITEM : informs
  CONTENT_ITEM ||--o{ CONTENT_VERSION : versions
  CONTENT_VERSION ||--o{ CONTENT_VARIANT : adapts
  CONTENT_VERSION ||--o{ CONTENT_APPROVAL : reviewed
  CONTENT_VERSION ||--o{ PUBLISHING_DESTINATION : targets
  PUBLISHING_DESTINATION ||--o{ PUBLISHING_ATTEMPT : attempts
  CAMPAIGN ||--o{ CAMPAIGN_CONTENT : includes
  CONTENT_ITEM ||--o{ CAMPAIGN_CONTENT : belongs
  WORKSPACE ||--o{ MEDIA_ASSET : stores
  MEDIA_ASSET ||--o{ MEDIA_RENDITION : transforms
  FEED_ITEM ||--o{ WORKSPACE_FEED_ITEM : appears_as
  WORKSPACE ||--o{ WORKSPACE_FEED_ITEM : personalizes
  WORKSPACE ||--o{ AUTOMATION_WORKFLOW : configures
  AUTOMATION_WORKFLOW ||--o{ AUTOMATION_RUN : executes
```

## 10. Indexing and constraints

Minimum patterns:
- `workspace_memberships`: unique `(workspace_id, user_id)`;
- tenant entities: composite `(workspace_id, id)` and query-specific `(workspace_id, status, created_at)`;
- feed: `(workspace_id, relevance_state, published_at)` via workspace association; provider/external ID unique where terms allow;
- scheduled publish: `(status, scheduled_at)` and `(workspace_id, scheduled_at)`;
- attempts: unique `(destination_id, attempt_number)` and unique idempotency key;
- approval queue: `(workspace_id, status, created_at)`;
- audit: `(workspace_id, occurred_at)`;
- usage ledger: `(workspace_id, occurred_at, category)`;
- automation runs: `(workspace_id, status, started_at)`.

Use composite foreign keys or scoped repository checks so a child cannot reference a parent from another workspace.

## 11. Data lifecycle

Define retention per data class: social cache, raw provider payloads, inbox content, AI prompts/outputs, generated media, audit logs, analytics snapshots, OAuth tokens and billing records. Support export/deletion, provider disconnect, token revocation and legal holds. Deletion propagates to storage, indexes, caches and derived data subject to lawful retention.

## 12. Growth-service entities

| Domain | Core entities / tables | Required constraints |
|---|---|---|
| Local Presence | `business_profile_connections`, `business_locations`, `business_location_groups`, `business_profile_change_requests`, `business_profile_posts`, `business_profile_media`, `location_sync_runs` | Workspace/brand scope; external resource IDs; verified status; source/retrieved timestamps; consent/policy state; Google-specific retention expiry |
| Reputation | `business_reviews`, `business_review_replies`, `business_review_events` | Provider review ID/location; moderation state; reply draft vs submitted response; approval actor/version; no unverified location data |
| WhatsApp | `whatsapp_business_accounts`, `whatsapp_phone_numbers`, `whatsapp_contacts`, `whatsapp_conversations`, `whatsapp_messages`, `whatsapp_message_templates`, `whatsapp_template_versions`, `whatsapp_consent_records`, `whatsapp_suppressions`, `whatsapp_flows`, `whatsapp_flow_versions`, `whatsapp_flow_runs`, `whatsapp_webhook_events`, `whatsapp_message_status_events`, `whatsapp_campaigns`, `whatsapp_assignments` | Recipient consent evidence and purpose; opt-out suppression; message/template status; provider IDs; encrypted PII; idempotent webhook/event handling |
| Website Studio | `website_projects`, `website_briefs`, `website_sitemaps`, `website_pages`, `website_page_revisions`, `website_components`, `website_themes`, `website_content_entries`, `website_domains`, `website_domain_verifications`, `website_deployments`, `website_deployment_events`, `website_redirects`, `website_forms`, `website_form_submissions`, `website_integrations`, `website_maintenance_tasks` | Tenant/brand ownership; immutable release IDs; verified domain ownership; isolated assets/builds; privacy/consent metadata for forms |
| UGC | `ugc_creators`, `ugc_creator_profiles`, `ugc_campaigns`, `ugc_briefs`, `ugc_invitations`, `ugc_applications`, `ugc_agreements`, `ugc_rights_grants`, `ugc_releases`, `ugc_deliverables`, `ugc_revision_requests`, `ugc_review_comments`, `ugc_approvals`, `ugc_payment_milestones`, `ugc_payout_records`, `ugc_usage_events`, `ugc_disclosures` | Rights scope/territory/term/channel/paid use; signed consent/release evidence; rights expiry; provenance; payment status evidence |
| Social Automation | `social_automation_recipes`, `automation_triggers`, `automation_actions`, existing `automation_workflows`, `automation_runs`, `automation_steps`, `automation_policy_decisions` | Connector capability and tenant policy rechecked at execution; recipient consent; idempotency; per-brand/account scopes; full audit trail |

Do not make provider payload JSON the canonical source of truth. Normalize the fields needed by the product, store raw responses only where permitted and under provider-specific retention. Keep sensitive message bodies, creator contracts, contact information, website form submissions and location data subject to role controls and deletion/export policy.
