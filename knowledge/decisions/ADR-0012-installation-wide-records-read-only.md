---
id: ADR-0012
status: accepted
scope: read-write-rules
created: 2026-12-01
source: FEAT-0001
---
# Installation-wide records are read-only for limited users

## Context
Some records apply to every sales channel: payment and shipping methods (with prices, tags, translations), and currencies. A limited user changing them changes other channels. Payment and shipping methods were already refused; FEAT-0001 found currencies were not (owner decision 2026-12-01). This extends ADR-0003 (shared records are read-only).

## Decision
`WriteGuardSubscriber::GLOBAL_RECORDS` refuses create, update and delete for limited users on `payment_method`, `shipping_method` and their children, and from 1.0.0 on `currency`, `currency_translation` and `currency_country_rounding`, even when the privilege is granted by hand. Which methods and currencies a channel offers stays editable per own channel (`sales_channel_currency` etc.). Customer groups (reachable only through SwagCommercial) are not limited in 1.0.0; FEAT-0002 decides.

## Alternatives considered
Leave them to ACL privileges alone: one hand-granted privilege changes every channel.

## Consequences
New installation-wide types need an explicit decision; the leak check flags them when reachable.
