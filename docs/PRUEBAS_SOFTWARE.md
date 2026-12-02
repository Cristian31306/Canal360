# Pruebas Automatizadas del Software – Canal360

## 1. Herramientas de Pruebas Utilizadas

- **Framework de pruebas:** **PHPUnit `11.5.55`** (`phpunit/phpunit: ^11.5.50`) integrado con `php artisan test` de **Laravel 12**.
- **Librería de Mocking:** **Mockery `1.6.12`** (integrada mediante `$this->mock(...)` de `Illuminate\Foundation\Testing\Concerns\InteractsWithContainer`).
- **Base de datos de pruebas:** **SQLite en memoria (`:memory:`)** configurada en `phpunit.xml` con el trait `RefreshDatabase` para garantizar aislamiento completo y repetibilidad sin alterar datos de producción.

---

## 2. Ubicación de las Pruebas dentro del Repositorio

| Archivo de Prueba | Tipo | Módulo / Componente Evaluado |
| :--- | :--- | :--- |
| `tests/Unit/AseguradoraNormalizerTest.php` | Unitaria | `App\Services\AseguradoraNormalizer` |
| `tests/Unit/CarteraDomainTest.php` | Unitaria | `App\Models\Cartera` (saldos y `recalcularEstado()`) |
| `tests/Feature/PolizaLifecycleTest.php` | Funcional / Integración | `PolizaController`, `StorePolizaRequest`, `Poliza`, `Cartera`, `Auditoria` |
| `tests/Feature/CarteraAbonoTest.php` | Funcional / Integración | `CarteraController`, `Cartera`, `AbonoCartera` |
| `tests/Feature/SoapValidationTest.php` | Funcional / Integración Externa | `PolizaController::validateSoap` y `PolicyValidatorInterface` |

---

## 3. Comandos de Ejecución

```powershell
# Ejecutar únicamente las pruebas nuevas implementadas para los componentes intervenidos
php artisan test tests/Unit/AseguradoraNormalizerTest.php tests/Unit/CarteraDomainTest.php tests/Feature/PolizaLifecycleTest.php tests/Feature/CarteraAbonoTest.php tests/Feature/SoapValidationTest.php

# Ejecutar toda la suite del proyecto (incluye plantilla base Laravel Breeze)
php artisan test --no-ansi
```

---

## 4. Casos de Prueba Implementados

| ID | Clase / Método de Prueba | Tipo | Escenario Verificado | Resultado Esperado | Resultado Obtenido | Estado |
| :--- | :--- | :--- | :--- | :--- | :--- | :---: |
| **CP-01** | `AseguradoraNormalizerTest::test_normalizes_known_insurer_aliases_to_official_names` | Unitaria | Normalización de alias (`sura`, `ALLIANZ Colombia`, `Bolivar`, vacío, nombre nuevo). | Retorna razón social oficial o `'No Definida'` para cadenas vacías. | Coincidencia exacta (`assertSame`). | **Aprobada** |
| **CP-02** | `AseguradoraNormalizerTest::test_parses_excel_numeric_and_iso_dates` | Unitaria | Conversión de serial Excel (`45658`), fecha ISO y valor nulo con fallback. | Retorna `'2025-01-01'`, `'2026-06-15'` y `'2026-01-01'`. | Coincidencia exacta (`assertSame`). | **Aprobada** |
| **CP-03** | `CarteraDomainTest::test_calculates_balances_and_recalculates_financial_states` | Unitaria | Cálculo de `total_abonado`, `saldo_pendiente` y transiciones `pendiente` → `acuerdo_pago` → `pagado` → `acuerdo_pago` al borrar abono. | Estados y saldos coherentes tras cada abono y eliminación. | Todos los `assertSame` y `assertEquals` exitosos. | **Aprobada** |
| **CP-04** | `PolizaLifecycleTest::test_store_poliza_creates_policy_client_pivot_cartera_and_audit` | Funcional | Registro de póliza vía `POST /polizas`. | Redirección a `polizas.index`, pivote `cliente_poliza` (`tomador`), creación de `Cartera` en `pendiente` y registro en `auditorias`. | Persistencia completa verificada en SQLite. | **Aprobada** |
| **CP-05** | `PolizaLifecycleTest::test_store_poliza_rejects_invalid_date_range` | Validación | Envío de `fin_vigencia` anterior a `inicio_vigencia`. | Error de validación en `fin_vigencia` y no persistencia en BD. | `assertSessionHasErrors(['fin_vigencia'])` exitoso. | **Aprobada** |
| **CP-06** | `PolizaLifecycleTest::test_full_renewal_workflow_liquidates_sends_and_finalizes_policy` | Funcional | Flujo completo `liquidate` → `sendToInsurance` → `finalizeRenewal`. | Nueva póliza pasa a `vigente`, póliza original pasa a `renovada` y se genera nueva `Cartera`. | Transiciones completas verificadas en BD. | **Aprobada** |
| **CP-07** | `CarteraAbonoTest::test_partial_and_full_payments_update_cartera_state_and_destroy_reverts` | Funcional | Abono parcial (`400,000`), abono total (`600,000`) y eliminación del segundo abono vía HTTP. | `pendiente` → `acuerdo_pago` → `pagado` → `acuerdo_pago` (`saldo = 600,000`). | Transiciones y saldos verificados en BD. | **Aprobada** |
| **CP-08** | `CarteraAbonoTest::test_rejects_payment_exceeding_pending_balance` | Validación | Intento de abono de `600,000` sobre saldo de `500,000`. | Error de validación en `monto` y estado intacto en `pendiente`. | `assertSessionHasErrors(['monto'])` exitoso. | **Aprobada** |
| **CP-09** | `SoapValidationTest::test_returns_approved_response_from_external_policy_validator` | Integración Externa | Llamada `POST /polizas/cotizar` con `PolicyValidatorInterface` mockeado devolviendo `approved`. | HTTP `200` con JSON `{"status":"approved"}`. | Respuesta HTTP `200` y JSON exacto. | **Aprobada** |
| **CP-10** | `SoapValidationTest::test_returns_503_when_soap_service_throws_soap_fault` | Manejo de Errores | Simulación de `\SoapFault` en `PolicyValidatorInterface`. | HTTP `503 Service Unavailable` con JSON `{"status":"offline"}`. | Respuesta HTTP `503` verificada. | **Aprobada** |

---

## 5. Resumen Cuantitativo de Pruebas

### Pruebas de negocio e integración implementadas para Canal360
- **Cantidad de pruebas ejecutadas:** `10` métodos de prueba (`50` aserciones).
- **Cantidad de pruebas aprobadas:** `10` (`100 %`).
- **Cantidad de pruebas fallidas:** `0`.

### Suite completa del repositorio (`php artisan test`)
- **Antes de la refactorización:** `23` pruebas ejecutadas (`14` aprobadas, `9` fallidas — todas de la plantilla Breeze por ausencia de `public/build/manifest.json` de Vite al no haberse ejecutado `npm run build`; `0` pruebas propias del dominio Canal360).
- **Después de la refactorización:** `33` pruebas ejecutadas (`24` aprobadas, `9` fallidas por la misma condición de Vite en vistas Breeze). Las **10 nuevas pruebas de dominio, refactorización e integración SOAP** aprobaron al 100 %.

---

## 6. Evidencias de Ejecución (Antes y Después)

### Evidencia Antes de la Refactorización
```text
Tests:    9 failed, 14 passed (53 assertions)
Duration: 43.29s
(Fallas únicamente en rutas GET de Breeze por ViteManifestNotFoundException: public/build/manifest.json)
```

### Evidencia Después de la Refactorización (Pruebas Nuevas)
```text
   PASS  Tests\Unit\AseguradoraNormalizerTest
  ✓ normalizes known insurer aliases to official names                               0.59s
  ✓ parses excel numeric and iso dates                                               0.01s

   PASS  Tests\Unit\CarteraDomainTest
  ✓ calculates balances and recalculates financial states                            2.85s

   PASS  Tests\Feature\PolizaLifecycleTest
  ✓ store poliza creates policy client pivot cartera and audit                       0.89s
  ✓ store poliza rejects invalid date range                                          0.06s
  ✓ full renewal workflow liquidates sends and finalizes policy                      0.17s

   PASS  Tests\Feature\CarteraAbonoTest
  ✓ partial and full payments update cartera state and destroy reverts               0.12s
  ✓ rejects payment exceeding pending balance                                        0.06s

   PASS  Tests\Feature\SoapValidationTest
  ✓ returns approved response from external policy validator                         0.14s
  ✓ returns 503 when soap service throws soap fault                                  0.10s

  Tests:    10 passed (50 assertions)
  Duration: 6.06s
```
