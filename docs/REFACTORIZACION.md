# Documentación de Refactorizaciones – Canal360

Este documento detalla las cinco mejoras estructurales implementadas directamente sobre el código fuente de **Canal360**, preservando intacto el comportamiento funcional observado por los usuarios y mejorando mantenibilidad, cohesión, testabilidad y cumplimiento de estándares.

---

## Mejora 1: Extracción de `FormRequest` y Unificación de Filtros en `PolizaController`

- **Descripción del problema:** `PolizaController` concentraba 484 líneas de código con reglas de validación de 20 campos duplicadas exactamente entre `store()` y `update()`, además de repetir los bloques de filtrado (`search`, `aseguradora_id`, `ramo_id`, `cliente_id`, `anio`) y carga de catálogos entre `index()` y `renewals()` (elevando la complejidad de `renewals()` a CCN = 11).
- **Rutas de los archivos intervenidos:**
  - `app/Http/Controllers/PolizaController.php`
  - `app/Http/Requests/PolizaRequest.php` *(nuevo)*
  - `app/Http/Requests/StorePolizaRequest.php` *(nuevo)*
  - `app/Http/Requests/UpdatePolizaRequest.php` *(nuevo)*
- **Fragmento de código antes de la modificación (`PolizaController.php`):**
```php
public function store(Request $request)
{
    $validated = $request->validate([
        'numero_poliza' => 'required|string|unique:polizas,numero_poliza',
        'aseguradora_id' => 'required|exists:aseguradoras,id',
        // ... 18 reglas repetidas también en update() ...
    ]);
    // ...
}
```
- **Fragmento de código después de la modificación (`PolizaController.php` y `StorePolizaRequest.php`):**
```php
public function store(StorePolizaRequest $request)
{
    $validated = $request->validated();
    // ...
}

public function renewals(Request $request)
{
    $tab = $request->get('tab', 'upcoming');
    $query = Poliza::with(['aseguradora', 'ramo', 'riesgo', 'clientes', 'polizaAnterior:id,liquidacion']);

    $this->applyRenewalTabFilter($query, $tab, $request->filled('anio'));
    $this->applyCommonFilters($query, $request, 'fin_vigencia');
    // ...
}
```
- **Técnica de refactorización aplicada:** *Extract Class* (`PolizaRequest`, `StorePolizaRequest`, `UpdatePolizaRequest`), *Extract Method* (`applyRenewalTabFilter`, `applyCommonFilters`, `catalogsForFilters`) y reemplazo de `if/elseif` por expresión `match`.
- **Principios y buenas prácticas utilizados:** SRP (*Single Responsibility Principle*), DRY (*Don't Repeat Yourself*), KISS.
- **Justificación técnica:** Separar la validación HTTP hacia objetos `FormRequest` de Laravel evita modificar el controlador cuando cambian las reglas de negocio de campos, y centralizar los filtros elimina la divergencia accidental entre las vistas de Pólizas y Renovaciones.
- **Beneficios obtenidos:** `PolizaController` bajó de 484 a 396 LOC (y de 262 a 197 LLOC); `renewals()` bajó su complejidad ciclomática de **11 a 2**.

---

## Mejora 2: Desacoplamiento de la Integración SOAP mediante Inversión de Dependencias

- **Descripción del problema:** El método `PolizaController::validateSoap()` instanciaba directamente `new \SoapClient(...)` con rutas y timeout (`3s`) acoplados al controlador, impidiendo probar el endpoint sin un servidor HTTP/SOAP activo y violando el Principio de Inversión de Dependencias (DIP).
- **Rutas de los archivos intervenidos:**
  - `app/Contracts/PolicyValidatorInterface.php` *(nuevo)*
  - `app/Services/SoapPolicyValidator.php` *(nuevo)*
  - `app/Providers/AppServiceProvider.php`
  - `config/services.php`
  - `.env.example`
  - `app/Http/Controllers/PolizaController.php`
- **Fragmento de código antes de la modificación (`PolizaController.php`):**
```php
public function validateSoap(Request $request)
{
    // ...
    $wsdlPath = public_path('soap/service.wsdl');
    $location = url('/soap/server.php');
    $client = new \SoapClient($wsdlPath, [
        'location' => $location,
        'connection_timeout' => 3,
        // ...
    ]);
    $response = $client->validatePolicy($documento, $valorAsegurado);
```
- **Fragmento de código después de la modificación (`PolizaController.php` + `SoapPolicyValidator.php`):**
```php
public function validateSoap(Request $request, PolicyValidatorInterface $policyValidator)
{
    $request->validate([
        'cliente_id' => 'required|exists:clientes,id',
        'valor_asegurado' => 'required|numeric',
    ]);

    $cliente = Cliente::findOrFail($request->cliente_id);

    try {
        $result = $policyValidator->validate((string) $cliente->numero_documento, (float) $request->valor_asegurado);

        return response()->json([
            'status' => $result['status'] ?? 'denied',
            'message' => $result['message'] ?? '',
        ]);
    } catch (\SoapFault $e) {
        logger()->error('SOAP Fault: '.$e->getMessage());

        return response()->json([
            'status' => 'offline',
            'message' => 'Los servicios centrales de validación están fuera de línea y no se pueden emitir pólizas por seguridad.',
        ], 503);
    }
}
```
- **Técnica de refactorización aplicada:** *Extract Interface* + *Extract Class* + *Dependency Injection* vía Service Container de Laravel (`AppServiceProvider::register`) y parametrización vía `config/services.php`.
- **Principios y buenas prácticas utilizados:** DIP (*Dependency Inversion Principle*), *Adapter Pattern*, configuración externalizada en `.env`.
- **Justificación técnica:** Permite intercambiar el proveedor SOAP por otro protocolo (REST/gRPC) o por un *Mock* en pruebas automatizadas sin tocar ni una línea del controlador.
- **Beneficios obtenidos:** Habilitó las pruebas automatizadas `SoapValidationTest` (aprobación y fallo `503` sin red) y eliminó parámetros hardcodeados.

---

## Mejora 3: Encapsulación de Reglas Financieras en `Cartera` y Atomicidad en `CarteraController`

- **Descripción del problema:** `CarteraController::storeAbono()` y `destroyAbono()` manipulaban directamente las transiciones de estado (`pagado`, `acuerdo_pago`, `pendiente`) con literales mágicos (`+ 0.01`), `destroyAbono()` carecía de `DB::transaction()`, `storeAbono()` leía `$cartera->total_abonado` sobre una instancia no refrescada, y `Cartera::getDiasEnCarteraAttribute()` podía fallar si `poliza` fuese nula.
- **Rutas de los archivos intervenidos:**
  - `app/Models/Cartera.php`
  - `app/Http/Controllers/CarteraController.php`
- **Fragmento de código antes de la modificación (`CarteraController.php`):**
```php
// En storeAbono():
if ($cartera->fresh()->saldo_pendiente <= 0) {
    $cartera->update(['estado' => 'pagado']);
} elseif ($cartera->estado === 'pendiente' && $cartera->total_abonado > 0) {
    $cartera->update(['estado' => 'acuerdo_pago']);
}

// En destroyAbono() (sin transacción):
$abono->delete();
if ($cartera->total_abonado <= 0) {
    $cartera->update(['estado' => 'pendiente']);
}
```
- **Fragmento de código después de la modificación (`Cartera.php` y `CarteraController.php`):**
```php
// En App\Models\Cartera:
public function recalcularEstado(): void
{
    $totalAbonado = (float) $this->abonos()->sum('monto');
    $saldoPendiente = max(0.0, (float) $this->valor_a_pagar - $totalAbonado);

    if ($saldoPendiente <= 0.0) {
        $nuevoEstado = self::ESTADO_PAGADO;
    } elseif ($totalAbonado > 0.0) {
        $nuevoEstado = self::ESTADO_ACUERDO_PAGO;
    } else {
        $nuevoEstado = self::ESTADO_PENDIENTE;
    }

    if ($this->estado !== $nuevoEstado) {
        $this->update(['estado' => $nuevoEstado]);
    }
}
```
- **Técnica de refactorización aplicada:** *Move Method* (hacia la entidad de dominio `Cartera`), *Replace Magic Number with Symbolic Constant* (`TOLERANCIA_SALDO`, `ESTADO_*`), y envoltura transaccional ACID (`DB::transaction`).
- **Principios y buenas prácticas utilizados:** Alta cohesión (*Information Expert* de GRASP), DRY, integridad transaccional.
- **Justificación técnica:** La entidad `Cartera` es la experta en sus abonos y saldo; concentrar allí `recalcularEstado()` evita discrepancias entre creación de abono, eliminación de abono e importación masiva.
- **Beneficios obtenidos:** Eliminación de duplicidad de reglas financieras, protección ACID al eliminar abonos y prevención de errores por relación nula (`?->`).

---

## Mejora 4: Modularización de Importación Masiva (`AseguradoraNormalizer`) y Eliminación de `\Serializable` Deprecado

- **Descripción del problema:** `ImportPolizasCommand::handle()` tenía una complejidad ciclomática de **25** (*Muy alta*) y `PolizasImport::model()` de **20**, duplicando el diccionario `$mapeoAseguradoras` y las funciones `mapAseguradoraName()` / `parseDate()`; además existía un bug de variable `$riesgo` indefinida cuando el riesgo ya estaba en caché, y los modelos `Poliza`, `Cliente` y `User` implementaban la interfaz `\Serializable` deprecada en PHP 8.1+ con bloques idénticos repetidos 3 veces.
- **Rutas de los archivos intervenidos:**
  - `app/Services/AseguradoraNormalizer.php` *(nuevo)*
  - `app/Console/Commands/ImportPolizasCommand.php`
  - `app/Imports/PolizasImport.php`
  - `app/Models/Poliza.php`, `app/Models/Cliente.php`, `app/Models/User.php`
- **Fragmento de código antes de la modificación (`ImportPolizasCommand.php`):**
```php
if (isset($this->cacheRiesgos[$riesgoKey])) {
    $riesgoId = $this->cacheRiesgos[$riesgoKey];
} else {
    $riesgo = Riesgo::firstOrCreate(['identificador' => $riesgoRef], ['tipo_riesgo' => 'General']);
    $riesgoId = $riesgo->id;
    $this->cacheRiesgos[$riesgoKey] = $riesgoId;
}
if (!$riesgo->clientes()->where('cliente_id', $clienteId)->exists()) { // Bug: $riesgo indefinido si venía de caché
```
- **Fragmento de código después de la modificación (`ImportPolizasCommand.php`):**
```php
if (! isset($this->cacheRiesgos[$key])) {
    $this->cacheRiesgos[$key] = Riesgo::firstOrCreate(
        ['identificador' => $ref],
        ['tipo_riesgo' => 'General']
    );
}

$riesgo = $this->cacheRiesgos[$key];
if (! $riesgo->clientes()->where('cliente_id', $clienteId)->exists()) {
    $riesgo->clientes()->attach($clienteId);
}
```
- **Técnica de refactorización aplicada:** *Extract Class* (`AseguradoraNormalizer`), *Decompose Method* (`clearExistingData`, `extractHeaders`, `readRow`, `importRow`, `resolve*`), y *Remove Dead/Deprecated Code*.
- **Principios y buenas prácticas utilizados:** DRY, SRP, compatibilidad con PHP 8.4, prevención de defectos en tiempo de ejecución.
- **Justificación técnica:** Reducir métodos de 20–25 caminos independientes a métodos de máximo 6 facilita la comprensión, las pruebas unitarias (`AseguradoraNormalizerTest`) y la corrección de bugs ocultos.
- **Beneficios obtenidos:** Complejidad ciclomática de `ImportPolizasCommand::handle()` reducida de **25 a 5** y `PolizasImport::model()` de **20 a 6**; 75 líneas repetidas eliminadas de los modelos.

---

## Mejora 5: Corrección de Tipos/PHPDoc y Estandarización PSR-12 con Laravel Pint

- **Descripción del problema:** El proyecto acumulaba **61 archivos** con incumplimientos de formato PSR-12, firmas de tipo inválidas en `CarteraExport::query()` y `PolizasExport::query()` (PHPDoc heredado apuntando a clase inexistente `Laravel\Scout\Builder`), y parámetros PHPDoc incorrectos y nullable implícitos deprecados en PHP 8.4 dentro de `AuditoriaHelper.php`.
- **Rutas de los archivos intervenidos:**
  - `app/Exports/CarteraExport.php`, `app/Exports/PolizasExport.php`
  - `app/Traits/AuditoriaHelper.php`
  - Todo el código fuente PHP del proyecto (`app/`, `routes/`, `database/`, `config/`, `public/soap/`, `tests/`) formateado con `vendor\bin\pint`.
- **Fragmento de código antes y después (`AuditoriaHelper.php` y `CarteraExport.php`):**
```php
// Antes:
* @param array|null $detalles Datos adicionales o cambios realizados
public function registrarAuditoria(string $accion, string $entidad, $id = null, array $nuevo = null, array $anterior = null)

// Después:
* @param  array<string, mixed>|null  $nuevo  Datos nuevos o adicionales
* @param  array<string, mixed>|null  $anterior  Estado anterior antes de la modificación
public function registrarAuditoria(string $accion, string $entidad, int|string|null $id = null, ?array $nuevo = null, ?array $anterior = null): void
```
- **Técnica de refactorización aplicada:** *Fix Type Declarations & PHPDoc* + *Automated Code Formatting* (`Laravel Pint`).
- **Principios y buenas prácticas utilizados:** Estándar **PSR-12**, compatibilidad estricta con **PHP 8.4**, legibilidad uniforme.
- **Justificación técnica:** Un código fuente adherido a PSR-12 y libre de deprecaciones de PHP 8.4 reduce la fricción en revisiones de código y elimina falsos positivos de análisis estático.
- **Beneficios obtenidos:** Incumplimientos de Laravel Pint reducidos de **61 archivos a 0** y reducción de **20 errores** en PHPStan nivel 2.
