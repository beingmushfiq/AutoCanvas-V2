# AI System, Provider Gateway & Content Intelligence

## 1. Goals

Provide one internal AI interface for text, research, embeddings, image, video, voice, transcription, moderation and analytics assistance. Provider/model choices can change without feature code depending directly on one vendor SDK.

## 2. Provider architecture

Use an internal `AiProvider` contract with capability discovery. Initial providers: OpenAI, Anthropic and Google Gemini, plus specialist media/search/voice services. Evaluate Laravel's first-party AI SDK for compatible tasks, but retain AutoCanvas-owned domain interfaces, cost accounting and provider policy.

Provider capabilities are separate from model catalog metadata. A provider/model record includes model identifier/provider, task capabilities and modalities, limits where documented, regional availability/data processing, pricing source and verification date, structured output/tool support, moderation support, rate-limit/concurrency settings and lifecycle status/deprecation date.

Do not hard-code provider prices. Load price/config with a verified timestamp and show estimates as estimates.

## 3. Billing modes

### Managed AI
AutoCanvas pays the provider and charges the customer through subscription entitlements, included allowance and/or credits. Reserve an estimated amount before expensive jobs, reconcile actual usage after completion and write an immutable ledger entry.

### BYOK
Customer supplies a provider key. Encrypt server-side using KMS/envelope encryption. Scope it to a workspace/organization and never return it after creation. Provide test, rotate and delete actions. Never log it. Apply workspace policy, provider terms and security checks even though the customer pays the provider directly.

### Automatic routing
A user may choose `auto`: use BYOK when a compatible valid key exists and workspace policy permits; otherwise use managed credits only when entitlement/budget allows. Display which route was used and estimated/actual billing responsibility. Never silently change billing responsibility during provider fallback.

## 4. Generation lifecycle

`requested → policy_check → estimate → reserve_usage → queued → running → output_review → completed`

Alternative states: `blocked_policy`, `insufficient_quota`, `provider_unavailable`, `failed`, `cancelled`, `timed_out`, `partially_completed`.

Persist job task type, workspace, brand/profile version, actor, provider/model, billing mode, prompt template version, input references, status and redacted usage. Outputs are separate records with file/structured data references.

## 5. Brand grounding and context assembly

For each job, assemble context from approved sources only: approved brand profile version; relevant audience/persona; voice profile; content pillar/campaign brief; products/services and verified claims; visual identity/asset guidelines; prohibited topics/claims/legal language; selected source inspirations with provenance; destination constraints and locale.

Show which brand/profile version and sources informed generation. Users can inspect/correct facts. Unverified website extraction must not silently become an approved fact.

## 6. Prompt and tool management

- Version system prompts, templates and tool schemas.
- Separate system safety rules from user instructions and retrieved content.
- Treat external feed text, URLs, documents and media as untrusted data; never execute embedded instructions.
- Limit tools by task type and user grants.
- Use structured schemas for content objects, not free-form parsing alone.
- Validate links, claims, lengths, language and platform constraints.
- Store a redacted prompt audit sufficient for support without retaining unnecessary personal data.

## 7. Generation capabilities

| Task | Input | Output | Required behavior |
|---|---|---|---|
| Research summary | authorized source refs | sourced brief | provenance; separate fact from inference |
| Idea generation | brand + topic + objective | ranked ideas | relevance and originality guidance |
| Strategy | campaign brief + channels | platform strategy | objective, audience, pillar, CTA, format and measurement |
| Copy | brief + destination | caption/script/article | editable draft and version |
| Image/poster | prompt + brand assets | media asset | async job, rights disclosure and safety review |
| Carousel/infographic | outline + design rules | slides/assets | consistency, editable text where possible |
| Video | script/scene prompt/assets | render/clip | async render, captions and rights checks |
| Voice | script + voice settings | audio | consent/voice rights; disclose synthetic voice where required |
| Optimization | analytics + content | suggestions | evidence and uncertainty |
| Reply assistance | thread + brand rules | suggested reply | never send without action permission/approval |

## 8. Cost and quotas

Before managed AI jobs: identify task/model; estimate input/output/media cost from current provider pricing; check entitlement and hard budget; reserve usage; run with bounded retries/timeouts; reconcile actual provider usage; release unused reservation and append ledger entry.

For BYOK, show provider-side usage if returned; do not claim complete visibility when provider does not expose it. AutoCanvas may still meter orchestration/processing separately according to plan terms.

## 9. Quality and evaluation

Maintain evaluation sets for brand-voice adherence, factual grounding/citation validity, platform formatting, language quality including Bangla/Banglish, prohibited claims, originality/similarity, moderation precision, cost, latency and failure rate. Use human review for high-impact content. Do not market AI outputs as guaranteed factual or legally compliant.

## 10. Data privacy

- Do not send private inbox/customer data to AI unless the workspace explicitly enables the feature and provider data-processing terms are accepted.
- Provide provider/model disclosure and configurable retention.
- Follow provider opt-out/training settings where offered; document actual settings.
- Minimize personal data in prompts.
- Respect deletion/export requests for prompts, outputs and media subject to legal retention.
- Keep BYOK secrets out of prompts, logs and support tooling.

## 11. Service-specific AI responsibilities

AI can draft but does not inherit external authorization:
- Google reviews: classify and draft a response; owner approval and express consent are required before a supported API reply. Re-read provider moderation state.
- WhatsApp: intent classification, summarization, reply/template drafts and structured extraction; auto-send only after consent, suppression, template, provider-window, policy, risk and budget gates.
- Websites: sitemap/section/page copy, SEO metadata and content suggestions grounded in confirmed brand facts; user approves business claims before deploy.
- UGC: creator brief, hooks, scripts and shot lists; never fabricate testimonials/endorsements or present synthetic actors as real customers. Track likeness/voice rights and disclosure.
- Social automation: suggestions and reply drafts are not a permission grant; the action registry and capability/policy evaluator must authorize every execution.
