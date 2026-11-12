---
paths:
  - 'app/Actions/Guests/**'
  - 'app/Actions/Guests/{GuestOtpRequestBudget,IssueGuestPhoneChallenge,PurgeGuestVerification}.php'
  - app/Actions/Guests/ManageGuestInvitation.php
---

# Guests

## Lock the current Owner before the public Wedding root
Guest access locks current Owner User → Wedding → current Owner membership → proof/Guest/RSVP. Revalidate a discovered Owner under the root; never acquire a new User lock after Wedding. Owner deactivation temporarily denies public access without invalidating the credential generation. Guest eligibility uses required event data/current dates, not legacy onboarding_status.

## Keep OTP reservations durable and delivery outside transactions
All rolling budgets use guest_otp_request_reservations as authoritative accounting; the existing database cache-lock row is only a transaction-held mutex, so cache clearing must not reset limits. Reserve with challenge persistence on the same MySQL connection. Issuance must start outside an enclosing transaction; deliver only after commit. Retain pending/unknown delivery reconciliation and any live proof/recovery when purging.

## Explicit recovery must not decrypt the previous encrypted original
Eloquent encrypted-cast dirty comparison decrypts both old and new ciphertext. For authorized generation replacement, reset only that attribute's in-memory original before setting the new encrypted token; otherwise corrupt ciphertext/lost previous keys break explicit recovery. Copy must still fail truthfully without rotation, and ordinary metadata must never decrypt or disclose the token.

## Keep restored responses dormant until a current single-use reconfirmation grant commits
Restore retains RSVP content/count/times and zero occupancy, advances moderation, and issues a Guest grant for min(24h, Jakarta wedding-date midnight), stored in UTC/exclusive. Reissue requires an expired pending cycle and invalidates prior grant/proof authority. Fresh reconfirm-purpose OTP binds Guest/Wedding/phone/moderation/grant/session; consume proof and grant only with successful RSVP commit, preserving count0/1. Date writers tighten the persisted ceiling before and after changes; never resurrect or extend an existing grant.

## Do not reveal reconfirmation eligibility during OTP issuance
Reconfirmation OTP issuance must return the same public shape/outcome for pending, active, removed and unknown phone identities under valid Wedding/invitation eligibility and shared budgets. Capture candidate binding internally but validate Guest/live-grant eligibility only after OTP possession; never issue a proof for an unknown/ineligible identity. Maintain grant date ceilings even when no shared invitation credential has yet been generated.
