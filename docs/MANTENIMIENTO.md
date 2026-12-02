# Plan de Mantenimiento y Evolución del Software – Canal360

## 1. Estado Actual del Software

Tras el proceso de evaluación estática, refactorización y validación automatizada, **Canal360** se encuentra en un estado operativo estable, con su código fuente PHP adherido al **100 % al estándar PSR-12** (`Laravel Pint`), una complejidad ciclomática promedio de **2.01** (y máxima de **11**, eliminando métodos críticos por encima de 20), duplicidad reducida al **12.73 %**, e integración SOAP desacoplada mediante inversión de dependencias (`PolicyValidatorInterface`).

Los flujos centrales del negocio —gestión del ciclo de vida de pólizas, máquina de estados de renovaciones, conciliación de cartera/abonos y validación externa SOAP— cuentan ahora con **10 pruebas automatizadas** (50 aserciones) ejecutables sobre SQLite en memoria.

---

## 2. Deuda Técnica Pendiente y Problemas que Requieren Atención Futura

1. **Complejidad residual en `Titulo360Controller::index` (CCN = 11) y duplicidad en resolutores de importación:**
   - Aunque `ImportPolizasCommand` y `PolizasImport` bajaron su complejidad de 25/20 a 6, ambos aún conservan métodos `resolveClienteId`, `resolveAseguradoraId` y `resolveRamoId` estructuralmente similares (lo que explica gran parte del 12.73 % de duplicidad restante), y `Titulo360Controller::index` permanece como el único método del proyecto con CCN > 10.
2. **Tipado estático estricto en modelos Eloquent y controladores secundarios (PHPStan):**
   - Persisten **216 avisos** en PHPStan nivel 2 debidos principalmente a la ausencia de `larastan/larastan` (métodos estáticos mágicos de Eloquent como `::create()`, `::where()`) y accesos dinámicos a propiedades de `Request` (`$request->campo` en `AuditoriaController`, `AseguradoraController`, `ClienteController`).
3. **Vulnerabilidades en dependencias de terceros (`composer audit`):**
   - Se detectaron **73 avisos de seguridad** en **14 paquetes** dentro de `vendor/` (principalmente `guzzlehttp/guzzle` y paquetes `symfony/*`). No fueron actualizados durante esta iteración para preservar estabilidad del `composer.lock`, pero requieren plan de actualización controlada.
4. **Compilación de assets Frontend en CI / entorno de pruebas:**
   - Las 9 pruebas de vistas heredadas de Laravel Breeze fallan cuando no existe `public/build/manifest.json` (`npm install && npm run build`).
5. **Cobertura de pruebas en módulos complementarios y Frontend:**
   - Módulos como `PrecioMineralController`, `Titulo360Controller`, `AseguradoraController` y componentes Vue 3 (`Create.vue`, `Show.vue`) aún no cuentan con pruebas automatizadas dedicadas.

---

## 3. Actividades de Mantenimiento Propuestas

| ID | Actividad de Mantenimiento | Tipo de Mantenimiento | Prioridad | Descripción Técnica |
| :--- | :--- | :--- | :---: | :--- |
| **M1** | Actualización de dependencias con avisos CVE (`composer update` controlado + pruebas de regresión) | **Preventivo / Correctivo** | **Alta** | Resolver los 73 avisos reportados por `composer audit` en `guzzlehttp/guzzle` y `symfony/*`, validando compatibilidad con Laravel 12 y PHP 8.4. |
| **M2** | Integrar `npm run build` o `$this->withoutVite()` en pipeline CI y corregir pruebas de vistas Breeze | **Adaptativo** | **Alta** | Garantizar que el 100 % de las 33 pruebas de `php artisan test` pasen en cualquier entorno limpio sin intervención manual. |
| **M3** | Extraer servicio compartido `CatalogImportResolver` para `ImportPolizasCommand` y `PolizasImport` | **Perfectivo** | **Media** | Unificar `resolveClienteId`, `resolveAseguradoraId`, `resolveRamoId` y `resolveRiesgoId` para reducir la duplicidad por debajo del 8 %. |
| **M4** | Instalar `larastan/larastan` y migrar accesos `$request->prop` a `$request->input('prop')` / `FormRequest` | **Preventivo** | **Media** | Reducir los 216 avisos restantes de PHPStan y alcanzar análisis limpio en nivel 3–4. |
| **M5** | Refactorizar `Titulo360Controller::index` (CCN = 11 → ≤ 5) y `AseguradoraController::update` / `ClienteController::update` | **Perfectivo** | **Media** | Extraer filtros y `FormRequest` siguiendo el mismo patrón aplicado exitosamente en `PolizaController`. |
| **M6** | Agregar pruebas automatizadas para exportaciones Excel (`PolizasExport`, `CarteraExport`) y componentes Vue (Vitest) | **Preventivo / Perfectivo** | **Baja** | Ampliar la red de seguridad de regresión hacia reportes y lógica reactiva del cliente. |

---

## 4. Recomendaciones para la Evolución del Sistema

1. **Integración Continua (CI/CD):** Configurar un flujo de GitHub Actions que ejecute automáticamente `vendor/bin/pint --test`, `vendor/bin/phpstan analyse`, `composer audit` y `php artisan test` en cada *Pull Request* hacia `main`.
2. **Estrategia de Resiliencia en Servicios Externos:** Evolucionar `SoapPolicyValidator` incorporando un patrón *Circuit Breaker* ligero (usando `Cache::remember` o contador de fallos) y reintentos con *backoff* cuando la aseguradora presente intermitencia.
3. **Observabilidad y Auditoría:** Mantener el uso obligatorio de `AuditoriaHelper` y evaluar la incorporación de *Health Checks* (`/up`) que monitoreen la conectividad con MySQL y la disponibilidad del servicio SOAP WSDL.
4. **Gobernanza de Estándares:** Mantener `Laravel Pint` como pre-commit hook o verificación obligatoria para conservar en cero los incumplimientos PSR-12 a medida que el equipo escale funcionalidades.
