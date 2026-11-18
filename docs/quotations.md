# Motor de cotizaciones (Fase 2)

## 1. Principio rector

**Todos los importes se calculan en el backend.** Los endpoints ignoran `subtotal`, `total`, `items`, `unit_price_snapshot` o cualquier importe enviado desde React, WhatsApp, Messenger o cualquier otro canal. Solo se aceptan identificadores, cantidades y banderas de intención; los precios se resuelven desde las tablas vigentes y los parámetros de `pricing_settings`/`config/support.php`.

La única excepción es `manual_distance_km`, y solo cuando el usuario autenticado tiene el permiso `configure integrations`.

## 2. Endpoints

Todas las rutas están bajo `/api` y requieren sesión (`auth`).

| Método | Ruta | Permiso / policy | Uso |
| --- | --- | --- | --- |
| `POST` | `/api/quotations/calculate` | `request quotations` o `approve quotations` + `view` de la solicitud | Calcular sin persistir |
| `POST` | `/api/quotations` | ídem | Emitir una cotización `draft` |
| `POST` | `/api/quotations/{q}/revise` | `revise` (solo admin, versiones no aceptadas) | Recalcular y emitir la versión siguiente |
| `POST` | `/api/quotations/{q}/send` | `send` (admin, `draft`) | `draft` → `sent` |
| `POST` | `/api/quotations/{q}/accept` | `accept` (dueño o admin, `sent` y vigente) | `sent` → `accepted` |
| `POST` | `/api/quotations/{q}/reject` | `reject` (dueño o admin, `sent`) | `sent` → `rejected` |
| `GET` | `/api/quotations` / `/api/quotations/{q}` | `view` | Listar/ver cotizaciones propias o todas |

Las respuestas son JSON plano (`JsonResource::withoutWrapping()`). Los importes de una cotización persistida se serializan como cadenas decimales (`"200.00"`); los del cálculo sin persistir como números.

## 3. Entrada del motor

`App\Data\QuotationCalculationInput`:

| Campo | Tipo | Validación |
| --- | --- | --- |
| `service_request_id` | `int` | Debe existir y el usuario poder ver la solicitud |
| `services` | `list<{service_id, quantity}>` | Al menos 1, sin duplicados, cantidad 1–50 |
| `include_diagnostic` | `bool` | Opcional, por defecto `false` |
| `manual_distance_km` | `float|null` | Requiere `configure integrations`; 0–10000 |
| `additional_charge_codes` | `list<string>` | Códigos activos de `additional_charges` |
| `notes` (solo `POST /quotations`) | `string|null` | Hasta 2000 caracteres |

Debe haber al menos un servicio o el diagnóstico. Cada servicio debe estar activo y permitir la modalidad de la solicitud (`service_modalities`).

## 4. Orden de cálculo

1. **Servicios:** se toma el precio vigente de `service_prices` para la fecha del cálculo, moneda `support.currency` e `is_active = true`; se multiplica por la cantidad.
2. **Diagnóstico:** precio vigente de `diagnostic_prices`, cantidad 1, concepto independiente.
3. **Cargos adicionales:** importe vigente de cada código activo de `additional_charges`.
4. **Subtotal:** suma de los conceptos anteriores.
5. **Descuentos globales:** `discount.percent` (0–100) y `discount.fixed`, limitados al subtotal. El descuento se distribuye proporcionalmente entre los ítems y el último absorbe el residuo para que la suma cuadre exactamente.
6. **Transporte:** solo para modalidades `pickup` y `home`; en `branch` es 0.
7. **Visita domiciliaria:** cargo fijo adicional solo en modalidad `home`.
8. **Impuestos:** `tax.rate` sobre `subtotal - descuentos + transporte + visita`.
9. **Total:** base imponible + impuestos.

Todos los redondeos son a 2 decimales (`round(..., 2)`).

Ejemplo con los valores por defecto: servicio de Bs 100 × 2 en modalidad `branch` → subtotal Bs 200, descuento 0, impuestos 0, total Bs 200. En `pickup` con 10 km → transporte `max(20, 5×10) × 2 = 100`, total Bs 300.

## 5. Transporte y distancias

`App\Contracts\DistanceProvider` tiene dos implementaciones, seleccionadas por `support.integrations.maps.driver`:

- `simulator` (por defecto): devuelve `MAPS_SIMULATED_DISTANCE_KM` (12 km). No hace llamadas de red.
- `osrm`: consulta `OSRM_URL/route/v1/driving/{lng},{lat};{lng},{lat}`. Es una **ruta real por carretera**, nunca una línea recta. Coordenadas de sucursal: `BRANCH_LATITUDE`/`BRANCH_LONGITUDE`. Timeouts explícitos de 3 s de conexión y 5 s de respuesta.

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

| Clave | Config fallback | Significado |
| --- | --- | --- |
| `transport.rate_per_km` | `TRANSPORT_RATE_PER_KM` (5) | Tarifa por km |
| `transport.minimum` | `TRANSPORT_MINIMUM` (20) | Transporte mínimo por trayecto |
| `transport.home_visit_charge` | `HOME_VISIT_CHARGE` (30) | Cargo de visita a domicilio |
| `transport.max_distance_km` | `MAX_DISTANCE_KM` (100) | Cobertura máxima |
| `transport.billable_trips` | `BILLABLE_TRIPS` (2) | Trayectos facturables |
| `transport.return_included` | `PICKUP_RETURN_INCLUDED` (true) | El regreso está incluido en `pickup` |
| `quotation.validity_days` | `QUOTATION_VALIDITY_DAYS` (15) | Días de `valid_until` |
| `tax.rate` | `TAX_RATE` (0) | Tasa de impuesto en porcentaje |
| `discount.percent` | `DISCOUNT_PERCENT` (0) | Descuento global porcentual |
| `discount.fixed` | `DISCOUNT_FIXED` (0) | Descuento global fijo |

Se pueden actualizar en lote con `PATCH /api/catalog/pricing-settings` (`manage prices`). El booleano se envía como `0`/`1` porque el contrato de la API es numérico. Las cadenas de `.env` se convierten con `filter_var`, de modo que `'false'` se interpreta correctamente.

**Pendiente de decisión del negocio:** moneda (BOB por defecto), decimales, régimen fiscal (IVA/IT) y si los precios de catálogo son con o sin impuestos. Por ahora `tax.rate = 0` y los descuentos globales son `0`.

## 7. Versiones, snapshot e inmutabilidad

- `quotations.code`: `COT-{año}-{6 aleatorias}`, único.
- `quotations.version`: `max(version) + 1` por solicitud; `unique(service_request_id, version)`.
- `quotations.calculation_snapshot`: entrada, modalidad, distancia y su origen, trayectos, tarifas, impuestos, descuentos, moneda e instante del cálculo.
- `quotation_items.unit_price_snapshot`: precio unitario congelado en cada ítem.
- Al revisar, `ReviseQuotationAction` recalcula **desde el snapshot de entrada** (no desde importes guardados), marca la versión anterior como `superseded` y emite una nueva.
- Una versión `accepted` o `superseded` no puede revisarse; una cotización `accepted` conserva sus importes aunque cambie el catálogo.
- `ChangeQuotationStatusAction` registra cada decisión en `quotation_approvals` con aprobador, decisión, nota y fecha. No se puede aceptar una cotización vencida.

## 8. Errores

| Situación | Respuesta |
| --- | --- |
| `PricingException` (sin precio vigente, modalidad no permitida, distancia fuera de cobertura, transición inválida, cotización vencida…) | `422` con `{"message": "..."}` |
| Sin sesión | `401` |
| Sin permiso / policy denegada | `403` |
| Error de validación | `422` con `errors` por campo |
| Proveedor OSRM caído | `PricingException` encadenando `DistanceProviderException`; sugiere distancia manual autorizada |

## 9. Pruebas

`tests/Feature/Pricing` cubre el motor y los drivers de distancia; `tests/Feature/Quotations` cubre la API, autorización, inmutabilidad de versiones y el rechazo de importes inyectados; `tests/Feature/Catalog` cubre altas, vigencia de precios y parámetros. Los tests usan SQLite en memoria, `Http::fake()` para OSRM y no realizan llamadas de red.
