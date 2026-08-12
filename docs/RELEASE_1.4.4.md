# Almoatamer Laravel v1.4.4

## WhatsApp inbound continuity

- A transient WasenderAPI health-check failure no longer changes an active
  channel to `error`.
- Correctly signed WasenderAPI webhooks continue to be accepted for channels
  in `active`, `draft`, or `error` state.
- Only the explicit `disabled` state blocks inbound webhook routing.
- Saved failed webhook events can be retried while the channel has a warning
  state.

## Regression coverage

- Verifies an inbound message is accepted after a failed provider health check.
- Verifies an `error` channel still accepts a signed webhook.
- Verifies a manually disabled channel rejects the same webhook.
