# Runbook: Social Account Token Revocation

## Trigger
Provider returns invalid/expired token, user disconnects, scope removed or security alert indicates credential compromise.

## Immediate actions
1. Mark connection `reauthorization_required` or `revoked`.
2. Stop queued actions that require the credential; re-check status in workers before any side effect.
3. Prevent token refresh loops and alert the account owner.
4. If compromise is suspected, revoke provider-side credentials where possible and rotate app/client secrets if affected.

## Recovery
- Ask an authorized account owner to reconnect through the official OAuth flow.
- Compare previously granted scopes with the newly granted scopes.
- Refresh capability registry and clearly show features no longer available.
- Revalidate scheduled jobs; do not automatically publish stale content when the user has not confirmed changed permissions.

## Close
Record disconnect/reconnect audit event and provider error class. Confirm there are no plaintext tokens in logs or support artifacts.
