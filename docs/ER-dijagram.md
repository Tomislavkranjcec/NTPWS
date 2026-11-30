# ER dijagram i model baze

Baza: MySQL 8 / MariaDB 10.4+, `utf8mb4`, InnoDB. Skripta: [`backend/database/schema.sql`](../backend/database/schema.sql).

```mermaid
erDiagram
    roles ||--o{ users : "ima"
    users ||--o{ news : "autor"
    users |o--o{ news : "zadnji uredio"
    news_categories ||--o{ news : "sadrži"
    images |o--o{ news : "naslovna slika"
    users |o--o{ images : "prenio"

    users ||--o{ reports : "prijavio"
    users |o--o{ reports : "dodijeljeno"
    report_categories ||--o{ reports : "kategorija"
    reports |o--o{ reports : "duplikat od"
    reports ||--o{ report_images : ""
    images ||--o{ report_images : ""
    reports ||--o{ report_status_history : "povijest"
    users |o--o{ report_status_history : "promijenio"
    reports ||--o{ report_votes : ""
    users ||--o{ report_votes : "glasa"
    reports ||--o{ report_comments : ""
    users ||--o{ report_comments : "piše"
    reports ||--o{ report_subscriptions : ""
    users ||--o{ report_subscriptions : "prati"
    users ||--o{ notifications : "prima"
    reports |o--o{ notifications : "odnosi se na"
    users |o--o{ activity_log : "izvršio"

    roles {
        tinyint id PK
        varchar code UK
        varchar name
        varchar description
    }
    users {
        int id PK
        tinyint role_id FK
        varchar email UK
        varchar password_hash
        varchar first_name
        varchar last_name
        varchar neighborhood
        bool is_active
        int points
        datetime created_at
        datetime updated_at
        datetime last_login_at
    }
    images {
        int id PK
        varchar stored_name UK
        varchar original_name
        varchar mime_type
        int size_bytes
        smallint width
        smallint height
        int uploaded_by FK
        datetime created_at
    }
    news_categories {
        smallint id PK
        varchar name UK
        varchar slug UK
        varchar description
        datetime created_at
        datetime updated_at
    }
    news {
        int id PK
        smallint category_id FK
        int author_id FK
        int updated_by FK
        int image_id FK
        varchar title
        varchar slug UK
        varchar summary
        mediumtext content
        enum status
        bool is_featured
        datetime published_at
        datetime created_at
        datetime updated_at
    }
    report_categories {
        smallint id PK
        varchar name UK
        varchar slug UK
        varchar description
        char color
        varchar icon
        varchar department
        bool is_active
    }
    reports {
        int id PK
        int user_id FK
        smallint category_id FK
        int assigned_to FK
        int duplicate_of FK
        varchar title
        text description
        decimal latitude
        decimal longitude
        varchar address
        enum address_source
        enum status
        enum priority
        bool is_anonymous
        int votes_count
        datetime created_at
        datetime updated_at
        datetime resolved_at
    }
    report_images {
        int report_id PK,FK
        int image_id PK,FK
        enum kind
    }
    report_status_history {
        int id PK
        int report_id FK
        varchar old_status
        varchar new_status
        varchar note
        int changed_by FK
        datetime created_at
    }
    report_votes {
        int report_id PK,FK
        int user_id PK,FK
        datetime created_at
    }
    report_comments {
        int id PK
        int report_id FK
        int user_id FK
        text body
        bool is_official
        bool is_hidden
        datetime created_at
    }
    report_subscriptions {
        int report_id PK,FK
        int user_id PK,FK
        datetime created_at
    }
    notifications {
        int id PK
        int user_id FK
        int report_id FK
        varchar type
        varchar message
        bool is_read
        datetime created_at
    }
    activity_log {
        bigint id PK
        int user_id FK
        varchar action
        varchar entity_type
        int entity_id
        varchar details
        varchar ip_address
        datetime created_at
    }
    geocode_cache {
        char cache_key PK
        enum query_type
        mediumtext response_json
        datetime fetched_at
    }
    rate_limits {
        char bucket PK
        datetime window_start
        int hits
    }
```

## Pravila brisanja povezanih zapisa

| Strani ključ | Pravilo | Obrazloženje |
|---|---|---|
| `news.category_id → news_categories` | **RESTRICT** | Kategorija s vijestima ne može se obrisati; API vraća `409` s porukom. |
| `news.author_id → users` | RESTRICT | Korisnici se ne brišu nego deaktiviraju – autorstvo ostaje sačuvano. |
| `news.image_id → images` | SET NULL | Brisanjem slike vijest ostaje, samo bez slike. |
| `reports.category_id → report_categories` | RESTRICT | Kategorija s prijavama se ne briše, nego deaktivira. |
| `reports.user_id → users` | RESTRICT | Kao kod vijesti. |
| `reports.assigned_to → users` | SET NULL | |
| `reports.duplicate_of → reports` | SET NULL | Brisanjem izvorne prijave duplikat ostaje. |
| `report_images, report_status_history, report_votes, report_comments, report_subscriptions, notifications → reports` | **CASCADE** | Ovisni zapisi nemaju smisla bez prijave. |
| `users.role_id → roles` | RESTRICT | Uloga koja se koristi ne može se obrisati. |
| `activity_log.user_id`, `images.uploaded_by` | SET NULL | Zapisnik ostaje i kad korisnik nestane. |

## Ograničenja i indeksi

- `users.email` je **UNIQUE** – nije moguće dvaput registrirati istu e-mail adresu (dodatno provjereno i u kodu, `409`).
- jedinstveni `slug` za vijesti i kategorije; jedan glas po korisniku po prijavi (složeni primarni ključ)
- indeksi: `news(status, published_at)` za javni popis, `reports(status, created_at)`, `reports(latitude, longitude)` za
  pretragu u blizini (grubi filtar kvadratom, zatim haversine formula)

## Transakcije

Transakcija se koristi kad jedna radnja mijenja više povezanih zapisa:
- **nova prijava**: prijava + prvi zapis povijesti + praćenje + bodovi autoru
- **promjena statusa**: prijava + povijest + obavijesti pratiteljima + bodovi (kod rješavanja) + zapisnik
- **označavanje duplikata**: prijava + prebacivanje pratitelja na izvornu prijavu + povijest
- **glas**: glas + brojač `votes_count` + praćenje
- **promjena uloge / deaktivacija**: provjera da ostaje barem jedan aktivni administrator + izmjena + zapisnik
- **zamjena/brisanje slike vijesti**, **brisanje vijesti/prijave** sa slikama
