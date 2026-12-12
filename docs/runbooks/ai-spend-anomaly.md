# Runbook: AI Spend Anomaly or Credit Mismatch

## Trigger
Unexpected managed AI cost, rapid credit depletion, reservation mismatch or provider usage spike.

## Immediate actions
1. Identify tenant, provider/model, task type, time window and affected job IDs.
2. Apply workspace/provider spend cap or pause expensive generation classes if harm may continue.
3. Do not delete ledger entries; preserve raw reconciliation evidence with secrets/PII redacted.
4. Check for retry storms, duplicate triggers, workflow loops, prompt/media size spikes or provider price changes.

## Investigation
- Compare estimated, reserved and actual usage per idempotency key.
- Confirm managed vs BYOK route for each job.
- Check provider usage console/response metadata and configured price verification date.
- Check automation runs, concurrency, queue retries and abuse/security signals.

## Recovery
- Stop duplicated runs and correct workflow caps.
- Append compensating ledger entries; never rewrite immutable history.
- Notify affected customer according to billing policy.
- Rotate keys if exposure is suspected.

## Close
Restore service gradually, monitor spend, document root cause and add regression tests/alerts.
