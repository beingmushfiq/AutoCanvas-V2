# Initial Product & Engineering Risk Register

Risk scores are qualitative starting points. The owner must reassess likelihood/impact during implementation and before launch.

| ID | Risk | Likelihood / impact | Mitigation | Owner |
|---|---|---|---|---|
| R-01 | Social API permissions or app approval unavailable/delayed | High / High | Start app registration early; adapter fixtures; capability-gated UX; phase launch by connector | Integrations lead |
| R-02 | Platform API changes, quotas or commercial access costs | High / High | Provider abstraction; quota telemetry; verified connector matrix; contingency budgets | Integrations lead |
| R-03 | Broad discovery cannot legally/technically cover all platform content | High / High | Authorized-source definition; license providers; provenance/coverage labels; no scraping bypass | Product + Legal |
| R-04 | Duplicate/incorrect public posts after timeout or retry | Medium / Critical | Idempotency, publish_unknown state, reconciliation, kill switch, tests | Publishing lead |
| R-05 | Cross-tenant data leak | Medium / Critical | Tenant scope enforcement, composite constraints, negative tests, security review | Backend lead |
| R-06 | OAuth/BYOK secret exposure | Medium / Critical | KMS encryption, secret redaction, rotation, least privilege, security scanning | Security owner |
| R-07 | AI prompt injection or unapproved actions | High / High | Untrusted-input treatment, narrow tools, runtime policy check, approval and evals | AI lead |
| R-08 | AI/media cost overrun | High / High | Pre-reservation, hard budgets, quotas, retry caps, anomaly alerts, BYOK clarity | Billing + AI lead |
| R-09 | Video processing cost/latency exceeds budget | High / Medium | Async processing, size/duration limits, queue isolation, provider cost comparison | Media lead |
| R-10 | Incorrect AI-generated brand claims or misleading content | Medium / High | Approved brand facts, citation/provenance, claims rules, human review | Product + AI lead |
| R-11 | Private messages processed without sufficient consent/disclosure | Medium / High | Admin opt-in, minimization, provider DPA review, AI privacy controls | Privacy owner |
| R-12 | Multi-tenant/agency model becomes difficult to reason about | Medium / High | Explicit hierarchy, authorization matrix, data relationship tests | Architecture owner |
| R-13 | Global launch creates tax/privacy/payment obligations not covered | High / High | Market readiness flags, legal review, staged payment enablement | Business owner |
| R-14 | Product scope causes long time-to-market | High / High | Modular phase plan, vertical slices, measurable exit criteria, no premature microservices | Product owner |
| R-15 | Provider-specific analytics cannot be compared consistently | High / Medium | Metric dictionary, source/definition/freshness labels, no false normalization | Analytics lead |
| R-16 | User mistakenly assumes autopilot can perform unsupported actions | Medium / High | Visible capability registry, policy summary, confirm destination, audit trail | Product + UX |

## Review procedure

For each risk, record status (Open/Monitoring/Mitigated/Accepted), next review date and evidence. Critical risks require an explicit owner and mitigation before production. Update this register after incidents, provider policy changes or architecture decisions.

## Additional service risks

| ID | Risk | Impact | Mitigation |
|---|---|---|---|
| R-17 | Google GBP third-party policy prevents planned shared-project client automation | Critical | No assumed SaaS proxy; obtain written Google/partner guidance; disable blocked capabilities and Autopilot; provide manual fallback |
| R-18 | WhatsApp recipient consent or template status is invalid | Critical | Consent ledger, suppression, pre-send policy evaluation, template status sync, audit and kill switch |
| R-19 | Website tenant code/build compromises another site or platform secrets | Critical | isolated build sandbox, egress/secret controls, static block editor first, security scans and restore tests |
| R-20 | UGC asset is used outside its licensed rights | High | machine-readable rights grants, channel/territory/term/paid-use checks, expiry alerts and distribution hard stops |
| R-21 | Social automation becomes spam or policy manipulation | High | prohibited action catalogue, recipient caps, consent, app policy checks, review gates and emergency stop |
