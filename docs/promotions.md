# Promociones, combos, cupones y descuentos (Fase 3)

## 1. Principio rector

**Todos los importes se calculan en el backend.** El motor de descuentos (`App\Services\Pricing\DiscountEngine`) recibe solo identificadores, cantidades, un código de cupón y, opcionalmente, un importe manual autorizado. Nunca acepta porcentajes, importes ni totales calculados en React o en un canal externo.

El descuento manual es la única excepción: se acepta un importe, pero solo si el usuario autenticado tiene el permiso `approve quotations`, si indica un motivo y si el motor vuelve a validar al autorizador contra la base de datos.

## 2. Endpoints

Todas las rutas están bajo `/api` y requieren sesión (`auth`).

| Método   | Ruta                          | Permiso                                 | Uso                                                                    |
| -------- | ----------------------------- | --------------------------------------- | ---------------------------------------------------------------------- |
| `GET`    | `/api/promotions`             | `view promotions` o `manage promotions` | Listar promociones. Sin `manage promotions` solo devuelve las vigentes |
| `POST`   | `/api/promotions`             | `manage promotions`                     | Crear promoción                                                        |
| `PATCH`  | `/api/promotions/{promotion}` | `manage promotions`                     | Actualizar promoción                                                   |
| `DELETE` | `/api/promotions/{promotion}` | `manage promotions`                     | Desactivar (`is_active = false`)                                       |
| `GET`    | `/api/combos`                 | Sesión                                  | Listar combos. Sin `manage combos` solo devuelve los vigentes          |
| `POST`   | `/api/combos`                 | `manage combos`                         | Crear combo                                                            |
| `PATCH`  | `/api/combos/{combo}`         | `manage combos`                         | Actualizar combo                                                       |
| `DELETE` | `/api/combos/{combo}`         | `manage combos`                         | Desactivar                                                             |
| `GET`    | `/api/coupons`                | `manage promotions`                     | Listar cupones con usos                                                |
| `POST`   | `/api/coupons`                | `manage promotions`                     | Crear cupón                                                            |
| `PATCH`  | `/api/coupons/{coupon}`       | `manage promotions`                     | Actualizar cupón                                                       |
| `DELETE` | `/api/coupons/{coupon}`       | `manage promotions`                     | Desactivar                                                             |

Las cotizaciones aceptan `combo_ids`, `coupon_code`, `manual_discount_amount` y `manual_discount_reason` en `POST /api/quotations/calculate` y `POST /api/quotations`. Ver `docs/quotations.md`.

Las respuestas son JSON plano (`JsonResource::withoutWrapping()`).

## 3. Promociones

Tabla `promotions` (+ `promotion_services`, `promotion_modalities`).

| Campo                         | Significado                                                       |
| ----------------------------- | ----------------------------------------------------------------- |
| `name`, `code`, `description` | Identificación; `code` se normaliza a mayúsculas y es único       |
| `discount_type`               | `percent` o `fixed` (`App\DiscountType`)                          |
| `discount_value`              | Porcentaje o importe según el tipo                                |
| `applies_to`                  | `all`, `service`, `category` o `customer` (`App\DiscountScope`)   |
| `service_category_id`         | Obligatorio en la práctica para `category`                        |
| `customer_id`                 | Obligatorio en la práctica para `customer`                        |
| `min_quantity`                | Cantidad mínima acumulada de las líneas elegibles (por defecto 1) |
| `min_amount`                  | Base mínima elegible; si no se alcanza, la promoción se omite     |
| `max_discount_amount`         | Tope propio de la promoción                                       |
| `starts_at`, `ends_at`        | Temporada; `null` significa sin límite                            |
| `max_uses`, `used_count`      | Límite global de canjes y contador                                |
| `is_cumulative`               | Puede convivir con otros descuentos                               |
| `is_active`                   | Interruptor administrativo                                        |
| `promotion_services`          | Servicios elegibles cuando `applies_to = service`                 |
| `promotion_modalities`        | Modalidades permitidas; vacío = todas                             |

Una promoción se considera disponible si está activa, dentro de su temporada y con usos disponibles (`Promotion::scopeAvailableAt`).

## 4. Combos

Tabla `combos` (+ `combo_items`, `combo_modalities`).

- `individual_price`: suma de los servicios por separado (referencia comercial).
- `promotional_price`: precio que se cobra. `discount_amount` se calcula en el backend como `individual_price - promotional_price`; no se acepta del cliente.
- `items`: servicios con cantidad (`combo_items.quantity`).
- `modalities`: modalidades en las que se ofrece; vacío = todas.
- `starts_at`, `ends_at`, `is_active`: vigencia.

En una cotización un combo se agrega como **un solo ítem** `concept_type = combo` valorado a `promotional_price`. Los servicios del combo no se cotizan por separado, por lo que quedan excluidos de promociones, cupones y descuento manual.

## 5. Cupones

Tabla `coupons` (+ `coupon_services`, `coupon_redemptions`).

| Campo                               | Significado                         |
| ----------------------------------- | ----------------------------------- |
| `code`                              | Único; se normaliza a mayúsculas    |
| `discount_type`, `discount_value`   | `percent` o `fixed`                 |
| `max_discount_amount`               | Tope propio del cupón               |
| `min_amount`                        | Subtotal mínimo para aplicarlo      |
| `max_uses`                          | Usos totales permitidos             |
| `uses_per_customer`                 | Usos permitidos por cliente         |
| `is_cumulative`                     | Puede convivir con otros descuentos |
| `starts_at`, `ends_at`, `is_active` | Vigencia                            |
| `coupon_services`                   | Servicios elegibles; vacío = todos  |

El cupón se busca por código sin distinguir mayúsculas. Se rechaza (y se registra el motivo en el snapshot) si no existe, no está vigente, agotó sus usos, el cliente agotó sus usos, no es acumulable y ya hay otro descuento, o no alcanza el importe mínimo.

## 6. Descuento manual autorizado

- Se envía `manual_discount_amount` > 0 junto con `manual_discount_reason`.
- Requiere el permiso `approve quotations`; el `FormRequest` lo valida antes de llegar al motor.
- El backend fija `manual_discount_authorized_by` con el usuario autenticado; no se acepta un autorizador enviado por el cliente.
- `QuotationEngine::authorizedUserId()` vuelve a comprobar el permiso contra la base de datos antes de aplicarlo.
- La cotización persiste `manual_discount_amount`, `manual_discount_reason` y `manual_discount_authorized_by`, y se registra `manual_discount_applied` en `audit_logs`.

## 7. Orden determinista y acumulación

El motor aplica los descuentos en este orden:

1. **Descuento global heredado** (`discount.percent` + `discount.fixed` de `pricing_settings`), por compatibilidad con Fase 2.
2. **Promociones vigentes**, ordenadas por `id` ascendente.
3. **Cupón**, si se envió `coupon_code`.
4. **Descuento manual autorizado**.

Reglas:

- Cada regla solo puede tocar sus líneas elegibles (servicio, categoría o cliente).
- Una regla `is_cumulative = false` se omite si ya se aplicó otra regla (el descuento global heredado no bloquea la acumulación de las reglas de Fase 3; solo cuenta para el tope).
- `max_discount_amount` limita cada regla y `min_amount`/`min_quantity` la condicionan.
- El reparto por línea es proporcional al saldo disponible de cada línea; la última línea absorbe el residuo para que la suma cuadre exactamente a 2 decimales.
- **Tope global:** `discount.max_percent` (por defecto 100) y `discount.max_amount` (por defecto 0 = sin tope adicional) acotan el descuento total. Se aplica a cada regla contra la capacidad restante, nunca al final.

Los descuentos rechazados se guardan en `calculation_snapshot.discounts.rejected` con su motivo, para que la UI pueda explicar por qué no se aplicó un cupón o promoción.

## 8. Canje al aceptar

`ChangeQuotationStatusAction` invoca `RedeemQuotationDiscountsAction` cuando una cotización pasa de `sent` a `accepted`:

- Crea un registro en `coupon_redemptions` por la cotización (idempotente: no duplica si ya existe).
- Incrementa `promotions.used_count` por cada promoción aplicada según el snapshot.
- No consume nada de cotizaciones rechazadas ni de versiones reemplazadas.
- Registra `discounts_redeemed` en `audit_logs` con los identificadores consumidos.

El canje lee el snapshot inmutable, nunca el request.

## 9. Snapshot

`quotations.calculation_snapshot` incorpora:

```json
{
    "combos": [
        {
            "id": 1,
            "name": "...",
            "individual_price": 200,
            "promotional_price": 170,
            "services": []
        }
    ],
    "discounts": {
        "applied": [
            {
                "source": "promotion|coupon|manual|global",
                "id": 1,
                "name": "...",
                "type": "percent",
                "value": 10,
                "amount": 15
            }
        ],
        "rejected": [
            { "source": "coupon", "id": 2, "name": "CUPON", "reason": "..." }
        ],
        "coupon_id": 2,
        "manual_amount": 5
    }
}
```

Cada `quotation_item.discount_amount` guarda la parte de descuento asignada a esa línea.

## 10. Errores

| Situación                                             | Respuesta                                                                            |
| ----------------------------------------------------- | ------------------------------------------------------------------------------------ |
| Combo inactivo, fuera de vigencia o de otra modalidad | `422` con `PricingException`                                                         |
| Descuento manual sin permiso o sin motivo             | `422` con error de validación en `manual_discount_amount` / `manual_discount_reason` |
| Distancia manual sin `configure integrations`         | `422` en `manual_distance_km`                                                        |
| Sin sesión / sin permiso                              | `401` / `403`                                                                        |

Un cupón inválido **no** bloquea la cotización: se ignora y se registra el motivo en el snapshot, porque el cliente puede haber escrito un código caducado.

## 11. Pruebas

- `tests/Feature/Pricing/DiscountEngineTest.php`: alcances, temporadas, mínimos, acumulación, tope global, cupones, descuento manual autorizado.
- `tests/Feature/Promotions/PromotionApiTest.php`: CRUD y permisos, combos, cupones, cotización de combos, combinación de reglas y canje al aceptar.
- `tests/Feature/Quotations`: regresión de la API de cotizaciones y de la inmutabilidad de versiones.
