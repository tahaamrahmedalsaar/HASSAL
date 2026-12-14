# Identity & Accounts — ERD المعتمد

```mermaid
erDiagram
    USERS ||--o{ USER_CONTACTS : owns
    USERS ||--o{ USER_AUTH_CHALLENGES : receives
    USER_CONTACTS o|--o{ USER_AUTH_CHALLENGES : challenge_for
    USERS ||--o{ PERSONAL_ACCESS_TOKENS : authenticates_with

    USERS {
        bigint id PK
        char26 public_id UK
        varchar150 name
        varchar254 email UK
        varchar20 phone_e164 UK
        varchar255 password_hash
        varchar30 status
        datetime6 verified_at
        datetime6 last_login_at
    }
    USER_CONTACTS {
        bigint id PK
        bigint user_id FK
        varchar20 type
        varchar254 value
        boolean is_primary
        datetime6 verified_at
    }
    USER_AUTH_CHALLENGES {
        bigint id PK
        bigint user_id FK
        bigint user_contact_id FK
        varchar30 purpose
        char64 token_hash UK
        datetime6 expires_at
        datetime6 consumed_at
        smallint attempts
        smallint max_attempts
    }
    PERSONAL_ACCESS_TOKENS {
        bigint id PK
        varchar tokenable_type
        bigint tokenable_id
        varchar name
        varchar token
    }
```

## القيود المرجعية

| العلاقة | إلزامية؟ | ON DELETE | ON UPDATE |
|---|---|---|---|
| `user_contacts.user_id` → `users.id` | نعم | RESTRICT | RESTRICT |
| `user_auth_challenges.user_id` → `users.id` | نعم | RESTRICT | RESTRICT |
| `user_auth_challenges.user_contact_id` → `user_contacts.id` | لا | RESTRICT | RESTRICT |
| `personal_access_tokens.tokenable_id` | Polymorphic | لا يوجد FK | لا يوجد FK |

`idempotency_keys.scope_id` غير معروض لعدم إنشاء الجدول في المرحلة الحالية؛ عندما ينفذ لاحقًا يبقى polymorphic بلا FK ثابت.

## English note

All Identity-owned relationships are explicit. Delete and update restrictions preserve referenced records; polymorphic Sanctum and Idempotency identifiers do not receive fictitious foreign keys.
