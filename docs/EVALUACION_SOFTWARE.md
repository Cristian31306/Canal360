# Evaluación del Código Fuente – Canal360

## 1. Descripción del Proceso de Evaluación

La evaluación estática y estructural del proyecto **Canal360** (plataforma web para la gestión integral de pólizas, renovaciones, cartera y cotización de seguros para **CANAL ASESORES LTDA**) se ejecutó directamente sobre el código fuente propio ubicado en `app/`, `routes/` y `tests/`, excluyendo explícitamente dependencias de terceros (`vendor/`, `node_modules/`), archivos compilados y recursos autogenerados.

El proceso siguió una secuencia sistemática en dos cortes:
1. **Línea base (antes de la refactorización):** medición de tamaño (LOC/LLOC/CLOC), complejidad ciclomática por método y archivo, detección de bloques duplicados, verificación de estándares de codificación PSR-12, análisis estático de tipos y auditoría de vulnerabilidades en dependencias.
2. **Evaluación posterior:** re-ejecución con las mismas herramientas, parámetros y exclusiones tras implementar las cinco refactorizaciones y las pruebas automatizadas.

---

## 2. Herramientas Utilizadas

| Herramienta | Versión / Paquete | Propósito dentro de la evaluación |
| :--- | :--- | :--- |
| **PHPStan** | `phpstan/phpstan` `^2.3` (`2.3.7`) | Análisis estático de tipos, variables no definidas, PHPDocs inválidos, código muerto y firmas incompatibles. |
| **Laravel Pint** | `laravel/pint` `^1.24` (`PHP CS Fixer 3.94.2`) | Verificación y corrección automática de estándares de estilo PSR-12 y convenciones Laravel. |
| **Sebastian LinesOfCode & Complexity** | `sebastian/lines-of-code` `3.0.1` / `sebastian/complexity` `4.0.1` | Medición exacta mediante AST (`nikic/php-parser`) de LOC, CLOC, NCLOC, LLOC y complejidad ciclomática de McCabe por método y archivo. |
| **Detector de Duplicidad AST/Línea** | Script Python (`duplication.py`, ventana de 6 líneas normalizadas) | Cuantificación de líneas y bloques duplicados dentro de `app/`. |
| **Composer Audit** | `composer audit` (`Composer 2.8.3`) | Detección de avisos de seguridad (CVE/GHSA) en paquetes de terceros instalados en `vendor/`. |
| **PHPUnit** | `phpunit/phpunit` `^11.5` (`11.5.55`) | Ejecución de pruebas automatizadas unitarias y funcionales (regresión antes y después). |

---

## 3. Comandos Ejecutados y Configuración del Análisis

### Configuración aplicada
- **Alcance de análisis:** directorios `app/` y `routes/` (61 archivos PHP iniciales; 67 archivos PHP tras la modularización).
- **Exclusiones:** `vendor/`, `node_modules/`, `storage/`, `public/build/`.
- **Nivel de PHPStan:** `--level=2` con `--memory-limit=1G` (sin Larastan instalado, por lo que los métodos mágicos dinámicos de Eloquent se documentan como hallazgos de tipado estático pendiente).
- **Ventana de duplicidad:** bloques consecutivos de 6 líneas significativas (ignorando líneas en blanco, comentarios, llaves aisladas y sentencias `use`).

### Comandos ejecutados
```powershell
# 1. Verificación de estándares PSR-12 (modo auditoría sin modificar archivos)
vendor\bin\pint --test --format=json

# 2. Análisis estático con PHPStan (nivel 2)
vendor\bin\phpstan analyse app routes --level=2 --memory-limit=1G --no-progress

# 3. Medición de LOC y Complejidad Ciclomática por archivo y método
php "...\metrics.php" .

# 4. Cálculo de porcentaje de duplicidad en app/
python "...\duplication.py" .

# 5. Auditoría de vulnerabilidades en dependencias
composer audit --no-interaction

# 6. Ejecución de pruebas automatizadas
php artisan test --no-ansi
```

---

## 4. Problemas Identificados

Durante la evaluación inicial se detectaron múltiples problemas reales de diseño, calidad y estándares. Se priorizaron **cinco problemas principales** para su intervención directa:

| ID | Problema / Code Smell | Tipo de Problema | Archivo(s) y Ubicación | Causa Raíz | Impacto en Calidad | Solución Propuesta |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| **P1** | *Duplicate Code* y *Long Method* en consultas y validaciones de pólizas | Duplicidad y diseño | `app/Http/Controllers/PolizaController.php` (`index` L22-81, `renewals` L86-156, `store` L294-336, `update` L368-407) | Lógica de filtrado, catálogos y reglas de validación de 20 campos copiadas dentro del controlador. | Baja mantenibilidad, riesgo de divergencia entre creación y edición, `PolizaController` con 484 LOC y `renewals()` con CCN = 11. | Extraer `PolizaRequest`, `StorePolizaRequest` y `UpdatePolizaRequest`; unificar filtros en `applyCommonFilters()` y `catalogsForFilters()`. |
| **P2** | Alto acoplamiento a `\SoapClient` y violación de DIP | Acoplamiento / Testabilidad | `app/Http/Controllers/PolizaController.php` (`validateSoap` L436-483) | Instanciación directa de `new \SoapClient(...)` con rutas y timeout (`3s`) acoplados al controlador. | Imposibilita pruebas unitarias/funcionales aisladas sin servidor SOAP activo; viola SRP y DIP. | Crear `PolicyValidatorInterface` y `SoapPolicyValidator` configurables vía `config/services.php` e inyectados por contenedor. |
| **P3** | Lógica de estado financiero en controlador y falta de atomicidad | Cohesión / Fiabilidad | `app/Http/Controllers/CarteraController.php` (L103-170) y `app/Models/Cartera.php` (L32-54) | Transiciones de estado (`pagado`, `acuerdo_pago`, `pendiente`) escritas inline; número mágico `0.01`; `destroyAbono()` sin `DB::transaction()`; bug potencial en lectura de `$cartera->total_abonado` sin refrescar. | Riesgo de inconsistencia financiera ante fallos parciales y posible `NullPointer` en `getDiasEnCarteraAttribute()` si `poliza` es nula. | Encapsular constantes y `recalcularEstado()` en `Cartera`, usar operador null-safe `?->` y envolver `destroyAbono()` en `DB::transaction()`. |
| **P4** | Complejidad ciclomática muy alta en importación Excel + variable indefinida + `\Serializable` deprecado | Complejidad / Bug / *Dead Code* | `app/Console/Commands/ImportPolizasCommand.php` (CCN=25), `app/Imports/PolizasImport.php` (CCN=20), `app/Models/{Poliza,Cliente,User}.php` | Métodos monolíticos (`handle()` y `model()`) con mapeo de aseguradoras y fechas duplicado; bug `$riesgo` indefinido si existe en caché; interfaz `\Serializable` deprecada en PHP 8.1+. | `ImportPolizasCommand::handle()` supera el umbral crítico (>20); bug en tiempo de ejecución al repetir riesgo en Excel; 75 líneas duplicadas en modelos. | Extraer `AseguradoraNormalizer`, modularizar `ImportPolizasCommand` y `PolizasImport`, corregir caché de `Riesgo` y remover `\Serializable` redundante. |
| **P5** | Incumplimiento masivo de estándares PSR-12 y errores de tipado/PHPDoc | Estándares / Calidad estática | 61 archivos PHP del proyecto; `app/Exports/{CarteraExport,PolizasExport}.php` (L22); `app/Traits/AuditoriaHelper.php` (L16-19) | Ausencia de formateo automático con Pint en el flujo de trabajo; retornos sin tipo explícito (`Laravel\Scout\Builder`) y PHPDoc desalineado (`$detalles` vs `$nuevo`). | Dificulta lectura uniforme del equipo y genera falsos/reales errores en herramientas de análisis estático y PHP 8.4 (tipos nullable implícitos deprecados). | Corregir firmas y PHPDocs en `Exports` y `AuditoriaHelper`, y estandarizar todo el proyecto con `vendor/bin/pint`. |

---

## 5. Resultados de la Evaluación Inicial (Línea Base)

| Indicador Evaluado | Valor Inicial | Observación Técnica |
| :--- | :--- | :--- |
| **Archivos PHP analizados (`app/`)** | `61` | Excluyendo `vendor/` y `node_modules/`. |
| **Líneas de código totales (LOC)** | `4,665` | `4,253` NCLOC, `412` CLOC, `1,973` LLOC lógicas. |
| **Complejidad ciclomática promedio / máxima** | `2.18` / `25` | `ImportPolizasCommand::handle` (25) y `PolizasImport::model` (20) en rango alto/muy alto; 4 métodos > 10. |
| **Porcentaje de duplicidad (`app/`)** | `16.51 %` | `397` líneas duplicadas de `2,405` significativas (`73` bloques). |
| **Errores estáticos (PHPStan nivel 2)** | `236` | Incluye errores reales (`$riesgo` indefinido, `Scout\Builder`, PHPDoc) y métodos mágicos de Eloquent. |
| **Incumplimientos de estándar (Laravel Pint)** | `61` archivos | Inconsistencias de espacios, imports, llaves y comas finales PSR-12. |
| **Avisos de seguridad en dependencias (`composer audit`)** | `73` avisos en `14` paquetes | Concentrados en paquetes de terceros (`guzzlehttp/guzzle`, `symfony/*`, etc. en `vendor/`). |
| **Pruebas automatizadas existentes** | `23` (14 pasan, 9 fallan) | Solo pruebas base de Laravel Breeze (fallan 9 por falta de `public/build/manifest.json`); 0 pruebas de negocio Canal360. |

---

## 6. Evidencias Obtenidas

- Salida JSON de `vendor\bin\pint --test --format=json` registrando los **61 archivos** con incumplimientos iniciales.
- Salida JSON de `metrics.php` (AST `sebastian/lines-of-code` y `sebastian/complexity`) registrando `max_ccn = 25` y `PolizaController = 484 LOC`.
- Salida de `duplication.py` registrando `16.51 %` de duplicidad y los 73 bloques repetidos exactos.
- Salida de `vendor\bin\phpstan analyse app routes --level=2 --memory-limit=1G` con los 236 hallazgos iniciales.
- Registro de ejecución inicial de `php artisan test` (`Tests: 9 failed, 14 passed (53 assertions)`).
