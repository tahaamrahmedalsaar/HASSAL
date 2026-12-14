# ADR-005: Identity registration request validation

- **Status:** Accepted for Phase 6.2.
- **Date:** 10 December 2026.
- **Owner:** Identity module.
- **Scope:** HTTP input contract for guest registration. This decision does not create accounts, contacts, challenges, or API routes.

## Context

Registration input crosses an untrusted HTTP boundary. The request must constrain the accepted fields, reject account state and credential fields controlled by the server, and require exactly one contact channel. The database dictionary and Identity schema define `users.name` as 150 characters and `users.email` as nullable with a 254-character column. Yemeni mobile format and canonicalization already belong to Identity's `ContactNormalizer` (ADR-004).

The roadmap does not define a password strength policy. A concrete policy is required to avoid silently accepting arbitrarily weak or arbitrarily large passwords. The project uses Laravel 13 and Laravel's configured password hashing service; the default bcrypt implementation has a 72-byte input limit.

## Decision

1. Keep `RegisterRequest` in `app/Modules/Identity/Presentation/Http/Requests/`.
2. Registration is guest-accessible; `authorize()` permits the request. Abuse protection belongs at the route/throttling boundary and is not authorization of an individual account.
3. Require a string `name` up to the schema limit of 150 characters.
4. Require exactly one of `email` or `phone`: the selected channel is required when the other is absent, and is prohibited when the other is present.
5. Validate email syntax and cap its request length at the dictionary limit of 254. The application action must still pass the value through `ContactNormalizer` before comparison or persistence; request validation does not prove mailbox ownership.
6. Bound phone input to 512 characters, matching the normalizer's untrusted-input ceiling. Do not copy phone numbering rules into the request; `ContactNormalizer` remains the sole owner of Yemeni phone acceptance and E.164 conversion.
7. Require `password` and matching `password_confirmation`. The current Identity policy requires at least 12 characters and caps the input at 72 characters to avoid passing input beyond bcrypt's byte limit. Revisit the maximum if the configured password hasher changes. Laravel's `Password` rule centralizes the minimum policy.
8. Reject the presence of `status`, `verified_at`, `last_login_at`, `password_hash`, and `public_id` with the `missing` rule. These values remain system-owned.
9. Controllers must pass only `$request->validated()` values onward, then construct the Identity DTO. The FormRequest itself is not an application input object.
10. Keep this contract and documentation within the Identity module/docs; no global user request, model, migration, or shared validation component is added.

## Consequences

- The HTTP request fails early for missing/ambiguous contact selection, malformed email, oversized phone input, mismatched confirmation, and attempts to set protected account fields.
- Phone semantic checks and normalization remain centralized, preventing HTTP validation from diverging from lookup/storage rules.
- The 12-character password minimum and bcrypt-aligned cap are explicit decisions rather than accidental consequences of validation syntax.
- This request does not mitigate registration spam by itself; endpoint throttling and abuse monitoring must be applied when the registration route is wired.
- Validation does not guarantee uniqueness. The registration action and database unique constraints remain authoritative against races.

## Implementation

- `app/Modules/Identity/Presentation/Http/Requests/RegisterRequest.php`
- `app/Modules/Identity/Application/Services/ContactNormalizer.php`
- `app/Modules/Identity/Database/Migrations/2026_12_08_200000_align_users_table_for_identity.php`

## English summary

The Identity registration FormRequest allows guest registration, accepts one contact channel, bounds untrusted input, validates password confirmation, and rejects server-owned account fields. It uses the existing Identity contact normalizer for Yemeni phone semantics and does not persist data. Its consumer must use validated data only. Registration throttling, duplicate handling, DTO construction, persistence, and challenge issuance remain separate responsibilities.
