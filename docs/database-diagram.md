# Diagrama entidad-relación

Diagrama Mermaid de las relaciones de negocio de las fases 1 a 4. Las tablas de infraestructura de Laravel (sesiones, colas, caché, passkeys) se omiten para mantenerlo legible.

```mermaid
erDiagram
    users ||--o| customers : "perfil"
    users ||--o| technicians : "perfil"
    users ||--o{ conversation_assignments : "atiende"
    users ||--o{ quotation_approvals : "aprueba"

    customers ||--o{ customer_addresses : "tiene"
    customers ||--o{ service_requests : "solicita"
    customers ||--o{ quotations : "recibe"
    customers ||--o{ conversations : "participa"
    customers ||--o{ coupon_redemptions : "canea"
    customers ||--o{ payments : "paga"

    branches ||--o{ service_requests : "origen"

    service_categories ||--o{ services : "contiene"
    service_categories ||--o{ technician_specialties : "especialidad"
    services ||--o{ service_tasks : "incluye"
    services ||--o{ service_prices : "tarifa vigente"
    services }o--o{ modalities : "service_modalities"
    services }o--o{ promotions : "promotion_services"
    services }o--o{ combos : "combo_items"
    services }o--o{ coupons : "coupon_services"
    promotions }o--o{ modalities : "promotion_modalities"
    combos }o--o{ modalities : "combo_modalities"
    coupons ||--o{ coupon_redemptions : "usos"
    coupons ||--o{ quotations : "aplicado"

    channels ||--o{ conversations : "origen"
    conversations ||--o{ messages : "contiene"
    conversations ||--o{ conversation_assignments : "historial"

    service_requests ||--o{ request_items : "items"
    service_requests ||--o{ equipment : "equipos"
    service_requests ||--o{ request_status_history : "transiciones"
    service_requests ||--o{ service_visits : "visitas"
    service_requests ||--o{ quotations : "cotizaciones"
    service_requests ||--o{ payments : "pagos"
    technicians ||--o{ service_visits : "ejecuta"
    technicians ||--o{ technician_availability : "disponibilidad"

    quotations ||--o{ quotation_items : "conceptos"
    quotations ||--o{ quotation_approvals : "decisiones"
    quotations ||--o{ coupon_redemptions : "canje"
    payments ||--o{ payment_receipts : "comprobantes"

    backup_records ||--o{ backup_logs : "registros"
    backup_schedules ||--o{ backup_logs : "ejecuciones"

    users {
        bigint id PK
        string email UK
        string phone
        boolean is_active
    }
    customers {
        bigint id PK
        bigint user_id FK "nullable, unique"
        string name
    }
    branches {
        bigint id PK
        string code UK
        string name
        decimal latitude
        decimal longitude
        boolean is_active
    }
    service_requests {
        bigint id PK
        string code UK
        bigint customer_id FK
        bigint branch_id FK "nullable"
        bigint channel_id FK
        bigint modality_id FK
        string status
        decimal distance_km
    }
    quotations {
        bigint id PK
        string code UK
        bigint service_request_id FK
        bigint customer_id FK
        int version
        string status
        decimal total
    }
    quotation_items {
        bigint id PK
        bigint quotation_id FK
        decimal unit_price_snapshot
        decimal total
    }
    conversations {
        bigint id PK
        bigint customer_id FK
        bigint channel_id FK
        string status
        bigint assigned_to FK "nullable"
    }
    messages {
        bigint id PK
        bigint conversation_id FK
        string external_id UK "nullable"
        text body
    }
```

## Notas de cardinalidad

- `users` ↔ `customers` y `users` ↔ `technicians` son relaciones **uno a cero o uno** por el `user_id` único en los perfiles.
- `service_modalities`, `promotion_services`, `promotion_modalities`, `combo_items`, `combo_modalities` y `coupon_services` son tablas pivot; `combo_items` adicionalmente guarda `quantity`.
- `coupon_redemptions.coupon_id` + `customer_id` tienen índice compuesto para controlar `uses_per_customer`.
- `quotations.coupon_id` y `quotations.manual_discount_authorized_by` son FK opcionales con `nullOnDelete`; el descuento manual conserva importe y motivo aunque se elimine el autorizador.
- `quotations (service_request_id, version)` es único.
- `service_requests.branch_id` es nullable para solicitudes históricas; las nuevas solicitudes usan la sucursal seleccionada como origen del transporte y la cotización congela sus datos en `calculation_snapshot.branch`.
- `webhook_events (channel, external_id)` es único y `messages.external_id` es único cuando el canal externo lo provee.
