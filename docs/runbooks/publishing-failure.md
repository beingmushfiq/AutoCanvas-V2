# Runbook: Publishing Failure or Ambiguous Outcome

## Trigger
A scheduled post is late, provider returns an error/timeout, webhook is missing, or publish state is unknown.

## Safety first
1. Identify affected tenant, brand, account, post and idempotency key.
2. If widespread or incorrect content is being published, pause the affected connector/workflow using the kill switch.
3. Do not blindly retry a timeout: the provider may have accepted the post before the response was lost.

## Triage
- Check job state, attempt history, external request ID and provider response code.
- Check account capability, token validity, granted scopes, app review status and quota/rate-limit headers.
- Check provider status page and webhook delivery.
- Search the provider for the expected external post ID or content fingerprint using permitted API operations.

## Recovery
- If provider confirms accepted: reconcile as published and store external ID/permalink.
- If provider confirms not accepted: retry with the same idempotency key when supported; otherwise apply duplicate-detection policy and record attempt.
- If ambiguous: hold in `publish_unknown`, request operator review and do not send a second public post.
- If credentials revoked: pause dependent schedules and request reauthorization.

## Close
Notify affected user, record reason and action, reconcile analytics/webhook events, add post-incident tasks if systemic. Never mark published solely because a request was sent.
