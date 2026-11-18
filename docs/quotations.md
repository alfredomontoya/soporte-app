# Motor de cotizaciones (Fases 2, 3 y 4)

## 1. Principio rector

**Todos los importes se calculan en el backend.** Los endpoints ignoran `subtotal`, `total`, `items`, `unit_price_snapshot` o cualquier importe enviado desde React, WhatsApp, Messenger o cualquier otro canal. Solo se aceptan identificadores, cantidades y banderas de intención; los precios se resuelven desde las tablas vigentes y los parámetros de `pricing_settings`/`config/support.php`.

La única excepción es `manual_distance_km`, y solo cuando el usuario autenticado tiene el permiso `configure integrations`. El descuento manual se acepta como importe, pero solo con `approve quotations`, motivo y revalidación del autorizador en el motor. Ver `docs/promotions.md`.

## 2. Endpoints

Todas las rutas están bajo `/api` y requieren sesión (`auth`).

| Método | Ruta                                      | Permiso / policy                                                     | Uso                                      |
| ------ | ----------------------------------------- | -------------------------------------------------------------------- | ---------------------------------------- |
| `POST` | `/api/quotations/calculate`               | `request quotations` o `approve quotations` + `view` de la solicitud | Calcular sin persistir                   |
| `POST` | `/api/quotations`                         | ídem                                                                 | Emitir una cotización `draft`            |
| `POST` | `/api/quotations/{q}/revise`              | `revise` (solo admin, versiones no aceptadas)                        | Recalcular y emitir la versión siguiente |
| `POST` | `/api/quotations/{q}/send`                | `send` (admin, `draft`)                                              | `draft` → `sent`                         |
| `POST` | `/api/quotations/{q}/accept`              | `accept` (dueño o admin, `sent` y vigente)                           | `sent` → `accepted`                      |
| `POST` | `/api/quotations/{q}/reject`              | `reject` (dueño o admin, `sent`)                                     | `sent` → `rejected`                      |
| `GET`  | `/api/quotations` / `/api/quotations/{q}` | `view`                                                               | Listar/ver cotizaciones propias o todas  |

Las respuestas son JSON plano (`JsonResource::withoutWrapping()`). Los importes de una cotización persistida se serializan como cadenas decimales (`"200.00"`); los del cálculo sin persistir como números.

## 3. Entrada del motor

`App\Data\QuotationCalculationInput`:

| Campo                             | Tipo                           | Validación                                                                                   |
| --------------------------------- | ------------------------------ | -------------------------------------------------------------------------------------------- |
| `service_request_id`              | `int`                          | Debe existir y el usuario poder ver la solicitud                                             |
| `services`                        | `list<{service_id, quantity}>` | Obligatorio si no hay combos ni diagnóstico; sin duplicados, cantidad 1–50                   |
| `combo_ids`                       | `list<int>`                    | Combos vigentes y disponibles en la modalidad; no se combinan con sus servicios por separado |
| `include_diagnostic`              | `bool`                         | Opcional, por defecto `false`                                                                |
| `coupon_code`                     | `string                        | null`                                                                                        | Hasta 50 caracteres; si no es válido se ignora y se explica en el snapshot |
| `manual_discount_amount`          | `float                         | null`                                                                                        | Requiere `approve quotations`; 0–1 000 000                                 |
| `manual_discount_reason`          | `string                        | null`                                                                                        | Obligatorio si el importe manual es mayor que 0; hasta 500 caracteres      |
| `manual_distance_km`              | `float                         | null`                                                                                        | Requiere `configure integrations`; 0–10000                                 |
| `additional_charge_codes`         | `list<string>`                 | Códigos activos de `additional_charges`                                                      |
| `notes` (solo `POST /quotations`) | `string                        | null`                                                                                        | Hasta 2000 caracteres                                                      |

Debe haber al menos un servicio, un combo o el diagnóstico. Cada servicio debe estar activo y permitir la modalidad de la solicitud (`service_modalities`). El autorizador del descuento manual lo fija el backend con el usuario autenticado; no se acepta desde el request.

## 4. Orden de cálculo

1. **Servicios:** se toma el precio vigente de `service_prices` para la fecha del cálculo, moneda `support.currency` e `is_active = true`; se multiplica por la cantidad.
2. **Combos:** cada combo se agrega como un único ítem `combo` valorado a `promotional_price`; sus servicios internos no se cotizan ni reciben descuentos.
3. **Diagnóstico:** precio vigente de `diagnostic_prices`, cantidad 1, concepto independiente.
4. **Cargos adicionales:** importe vigente de cada código activo de `additional_charges`.
5. **Subtotal:** suma de los conceptos anteriores.
6. **Descuentos:** `DiscountEngine` aplica, en orden, descuento global heredado, promociones por `id`, cupón y descuento manual autorizado; cada regla respeta su alcance, vigencia, mínimos, tope propio, acumulabilidad y el tope global `discount.max_percent`/`discount.max_amount`. El importe se reparte proporcionalmente entre las líneas elegibles y el último absorbe el residuo.
7. **Transporte:** solo para modalidades `pickup` y `home`; en `branch` es 0.
8. **Visita domiciliaria:** cargo fijo adicional solo en modalidad `home`.
9. **Impuestos:** `tax.rate` sobre `subtotal - descuentos + transporte + visita`.
10. **Total:** base imponible + impuestos.

Todos los redondeos son a 2 decimales (`round(..., 2)`).

Ejemplo con los valores por defecto: servicio de Bs 100 × 2 en modalidad `branch` → subtotal Bs 200, descuento 0, impuestos 0, total Bs 200. En `pickup` con 10 km → transporte `max(20, 5×10) × 2 = 100`, total Bs 300.

## 5. Transporte y distancias

`App\Contracts\DistanceProvider` tiene dos implementaciones, seleccionadas por `support.integrations.maps.driver`:

- `simulator` (por defecto): devuelve `MAPS_SIMULATED_DISTANCE_KM` (12 km). No hace llamadas de red.
- `osrm`: consulta `OSRM_URL/route/v1/driving/{lng},{lat};{lng},{lat}`. Es una **ruta real por carretera**, nunca una línea recta. Timeouts explícitos de 3 s de conexión y 5 s de respuesta.

> **Múltiples sucursales (implementado en Fase 4):** el origen es la sucursal de la solicitud (`service_requests.branch_id` → `branches.latitude`/`longitude`). La sucursal usada se congela en `calculation_snapshot.branch`. Si una solicitud histórica no tiene sucursal, se usan `BRANCH_LATITUDE`/`BRANCH_LONGITUDE` como respaldo de una sola sucursal. Ver `docs/architecture.md`, decisión 17.

Prioridad para obtener la distancia:

1. `manual_distance_km` autorizado (`distance_source = manual`).
2. `service_requests.distance_km` ya registrada (`distance_source = request`).
3. Coordenadas de `customer_addresses` (usando `customer_address_id` de la solicitud) con el proveedor configurado (`distance_source = provider`).

Si no hay coordenadas o el proveedor falla, se lanza `PricingException` indicando que se requiere una distancia manual autorizada. Si la distancia supera `transport.max_distance_km`, se rechaza la cotización.

Cálculo: `transport_total = max(minimum, rate_per_km × distance_km) × billable_trips`.

- `pickup`: 2 trayectos (ida y vuelta) salvo que `transport.return_included` sea falso → 1.
- `home`: 2 trayectos más el cargo de visita domiciliaria.
- `branch`: sin transporte.

## 6. Parámetros administrables

`App\Services\Pricing\PricingSettings::SETTABLE_KEYS`:

| Clave                         | Config fallback                 | Significado                                  |
| ----------------------------- | ------------------------------- | -------------------------------------------- |
| `transport.rate_per_km`       | `TRANSPORT_RATE_PER_KM` (5)     | Tarifa por km                                |
| `transport.minimum`           | `TRANSPORT_MINIMUM` (20)        | Transporte mínimo por trayecto               |
| `transport.home_visit_charge` | `HOME_VISIT_CHARGE` (30)        | Cargo de visita a domicilio                  |
| `transport.max_distance_km`   | `MAX_DISTANCE_KM` (100)         | Cobertura máxima                             |
| `transport.billable_trips`    | `BILLABLE_TRIPS` (2)            | Trayectos facturables                        |
| `transport.return_included`   | `PICKUP_RETURN_INCLUDED` (true) | El regreso está incluido en `pickup`         |
| `quotation.validity_days`     | `QUOTATION_VALIDITY_DAYS` (15)  | Días de `valid_until`                        |
| `tax.rate`                    | `TAX_RATE` (0)                  | Tasa de impuesto en porcentaje               |
| `discount.percent`            | `DISCOUNT_PERCENT` (0)          | Descuento global porcentual heredado         |
| `discount.fixed`              | `DISCOUNT_FIXED` (0)            | Descuento global fijo heredado               |
| `discount.max_percent`        | `DISCOUNT_MAX_PERCENT` (100)    | Tope global porcentual sobre el subtotal     |
| `discount.max_amount`         | `DISCOUNT_MAX_AMOUNT` (0)       | Tope global absoluto; 0 = sin tope adicional |

Se pueden actualizar en lote con `PATCH /api/catalog/pricing-settings` (`manage prices`). El booleano se envía como `0`/`1` porque el contrato de la API es numérico. Las cadenas de `.env` se convierten con `filter_var`, de modo que `'false'` se interpreta correctamente.

**Decisión del negocio (confirmada):** moneda BOB con 2 decimales; por ahora sin IVA/IT (`tax.rate = 0`). Los precios de catálogo se interpretan **sin impuestos** y `tax.rate` es una única tasa general configurable que se **suma** al total cuando se active. Los descuentos globales heredados permanecen en `0`.

## 7. Versiones, snapshot e inmutabilidad

- `quotations.code`: `COT-{año}-{6 aleatorias}`, único.
- `quotations.version`: `max(version) + 1` por solicitud; `unique(service_request_id, version)`.
- `quotations.calculation_snapshot`: entrada, modalidad, sucursal de origen, combos, distancia y su origen, trayectos, tarifas, impuestos, descuentos aplicados/rechazados con su motivo, cupón, importe manual, moneda e instante del cálculo.
- `quotation_items.unit_price_snapshot`: precio unitario congelado en cada ítem; `discount_amount` guarda la parte de descuento asignada a la línea.
- Al revisar, `ReviseQuotationAction` recalcula **desde el snapshot de entrada** (no desde importes guardados), marca la versión anterior como `superseded` y emite una nueva.
- Una versión `accepted` o `superseded` no puede revisarse; una cotización `accepted` conserva sus importes aunque cambie el catálogo.
- `ChangeQuotationStatusAction` registra cada decisión en `quotation_approvals` con aprobador, decisión, nota y fecha. No se puede aceptar una cotización vencida. Al aceptar, `RedeemQuotationDiscountsAction` consume los usos de cupón y promoción leyendo el snapshot y audita `discounts_redeemed`.

## 8. Errores

| Situación                                                                                                                               | Respuesta                                                                                       |
| --------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------- |
| `PricingException` (sin precio vigente, modalidad no permitida, distancia fuera de cobertura, transición inválida, cotización vencida…) | `422` con `{"message": "..."}`                                                                  |
| Sin sesión                                                                                                                              | `401`                                                                                           |
| Sin permiso / policy denegada                                                                                                           | `403`                                                                                           |
| Error de validación                                                                                                                     | `422` con `errors` por campo                                                                    |
| Proveedor OSRM caído                                                                                                                    | `PricingException` encadenando `DistanceProviderException`; sugiere distancia manual autorizada |

## 9. Pruebas

`tests/Feature/Pricing` cubre el motor, los descuentos y los drivers de distancia; `tests/Feature/Quotations` cubre la API, autorización, inmutabilidad de versiones y el rechazo de importes inyectados; `tests/Feature/Promotions` cubre el CRUD y el canje; `tests/Feature/Catalog` cubre altas, vigencia de precios y parámetros; `tests/Feature/Admin` cubre usuarios, clientes, técnicos, sucursales, dashboard por rol y acceso a las páginas de administración. Los tests usan SQLite en memoria, `Http::fake()` para OSRM y no realizan llamadas de red.
