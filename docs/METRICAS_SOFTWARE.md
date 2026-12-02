# Métricas de Calidad del Software – Canal360

## 1. Métricas Iniciales (Antes de la Refactorización)

Las mediciones iniciales se obtuvieron sobre el código fuente propio de `app/` (excluyendo `vendor/`, `node_modules/` y archivos compilados) utilizando `sebastian/lines-of-code`, `sebastian/complexity`, `duplication.py`, `phpstan` (nivel 2), `laravel/pint --test` y `composer audit`:

- **Cantidad de archivos de código fuente (`app/`):** `61` archivos PHP.
- **Líneas de código:** `4,665` LOC totales (`4,253` NCLOC, `1,973` líneas lógicas LLOC, `412` líneas de comentario CLOC).
- **Métodos analizados:** `198` métodos.
- **Complejidad ciclomática:** promedio `2.18`; máxima `25` (`ImportPolizasCommand::handle`); `4` métodos con complejidad alta (>10) y `10` con complejidad moderada (6–10).
- **Porcentaje de duplicidad:** `16.51 %` (`397` líneas duplicadas sobre `2,405` líneas significativas analizadas; `73` bloques repetidos).
- **Problemas de calidad y diseño (PHPStan nivel 2):** `236` errores reportados.
- **Incumplimiento de estándares (Laravel Pint / PSR-12):** `61` archivos con infracciones de formato.
- **Posibles vulnerabilidades (`composer audit`):** `73` avisos en `14` paquetes de terceros en `vendor/`.
- **Deuda técnica estimada:** media-alta en módulos de importación masiva (`ImportPolizasCommand`, `PolizasImport`), controlador principal (`PolizaController`, 484 LOC) y ausencia total de pruebas unitarias/funcionales de dominio.

---

## 2. Métricas Posteriores a la Refactorización

Tras implementar las cinco refactorizaciones (extracción de `FormRequest`s, abstracción `PolicyValidatorInterface` / `SoapPolicyValidator`, encapsulación financiera en `Cartera`, extracción de `AseguradoraNormalizer` + modularización de importadores, limpieza de `\Serializable` y estandarización PSR-12), se re-ejecutaron exactamente las mismas herramientas:

- **Cantidad de archivos de código fuente (`app/`):** `67` archivos PHP (+6 archivos modulares nuevos: `PolicyValidatorInterface`, `SoapPolicyValidator`, `AseguradoraNormalizer`, `PolizaRequest`, `StorePolizaRequest`, `UpdatePolizaRequest`).
- **Líneas de código:** `4,755` LOC totales (`4,327` NCLOC, `1,933` líneas lógicas LLOC, `428` CLOC).
- **Métodos analizados:** `210` métodos.
- **Complejidad ciclomática:** promedio `2.01`; máxima `11` (`Titulo360Controller::index`); `1` método con complejidad alta (>10) y `13` con complejidad moderada (6–10).
- **Porcentaje de duplicidad:** `12.73 %` (`302` líneas duplicadas sobre `2,373` líneas significativas analizadas; `55` bloques repetidos).
- **Problemas de calidad y diseño (PHPStan nivel 2):** `216` errores reportados (resueltos los 20 errores reales de variables indefinidas, retornos inexistentes y PHPDocs inválidos; permanecen avisos por métodos mágicos Eloquent al no usar Larastan).
- **Incumplimiento de estándares (Laravel Pint / PSR-12):** `0` archivos con infracciones (`PASS` en todo el proyecto).
- **Posibles vulnerabilidades (`composer audit`):** `73` avisos en `14` paquetes de terceros (sin cambios, dado que la refactorización no actualizó versiones de `vendor/` para no romper compatibilidad).

---

## 3. Tabla Comparativa de Resultados

| Métrica o Indicador | Antes | Después | Variación |
| :--- | :---: | :---: | :---: |
| **Líneas de código totales (LOC en `app/`)** | 4,665 | 4,755 | +90 (+1.93 %) |
| **Líneas lógicas de código (LLOC en `app/`)** | 1,973 | 1,933 | -40 (-2.03 %) |
| **Líneas de comentario (CLOC en `app/`)** | 412 | 428 | +16 (+3.88 %) |
| **Cantidad de archivos PHP (`app/`)** | 61 | 67 | +6 (+9.84 %) |
| **Cantidad de métodos (`app/`)** | 198 | 210 | +12 (+6.06 %) |
| **Complejidad ciclomática máxima** | 25 | 11 | -14 (-56.00 %) |
| **Complejidad ciclomática promedio** | 2.18 | 2.01 | -0.17 (-7.80 %) |
| **Métodos con complejidad alta (>10)** | 4 | 1 | -3 (-75.00 %) |
| **Porcentaje de duplicidad** | 16.51 % | 12.73 % | -3.78 pp (-22.90 % relativo) |
| **Problemas de calidad / diseño (PHPStan nivel 2)** | 236 | 216 | -20 (-8.47 %) |
| **Incumplimiento de estándares (Pint / PSR-12)** | 61 archivos | 0 archivos | -61 (-100.00 %) |
| **Posibles vulnerabilidades (`composer audit`)** | 73 (14 pkgs) | 73 (14 pkgs) | 0 (pendiente en `vendor/`) |
| **Deuda técnica estimada** | Alta en Poliza/Import | Moderada-Baja | Reducción significativa |

---

## 4. Interpretación de las Variaciones

1. **Incremento controlado de archivos (+6) y LOC totales (+90) frente a reducción de LLOC (-40):**
   Al aplicar el Principio de Responsabilidad Única (SRP) y extraer clases especializadas (`SoapPolicyValidator`, `AseguradoraNormalizer`, `PolizaRequest`, `StorePolizaRequest`, `UpdatePolizaRequest`), aumentó el número de archivos y líneas estructurales (namespaces, imports, firmas y PHPDocs), pero **disminuyeron las líneas lógicas ejecutables (LLOC)** gracias a la eliminación de código duplicado y métodos `\Serializable` redundantes.
2. **Caída drástica de la complejidad ciclomática máxima (-56 %):**
   `ImportPolizasCommand::handle()` pasó de **CCN = 25** (rango *Muy alto*) a **CCN = 5** (rango *Bajo*), `PolizasImport::model()` de **20** a **6**, y `PolizaController::renewals()` de **11** a **2**, eliminando 3 de los 4 métodos críticos del sistema.
3. **Reducción del 22.9 % relativo en duplicidad de código:**
   Centralizar reglas de validación de pólizas, filtros de consulta, normalización de aseguradoras/fechas y serialización redujo las líneas duplicadas de 397 a 302.
4. **Cumplimiento total de PSR-12 (100 %):**
   Pasar de 61 archivos con fallos de estilo a **0** garantiza uniformidad sintáctica y legibilidad en todo el repositorio.

---

## 5. Representación Polimétrica de Componentes Clave

Siguiendo el enfoque de vista polimétrica (*altura = LOC*, *ancho = cantidad de métodos*, *color = nivel de complejidad ciclomática máxima*), se comparan cuatro componentes críticos intervenidos:

| Componente | LOC (Antes → Después) | Métodos (Antes → Después) | CCN Máx. (Antes → Después) | Clasificación de Color (Antes → Después) |
| :--- | :---: | :---: | :---: | :--- |
| **`PolizaController`** | 484 → 396 | 14 → 17 | 11 → 6 | Rojo (Alta) → Amarillo (Moderada) |
| **`ImportPolizasCommand`** | 279 → 292 | 3 → 11 | 25 → 6 | Rojo Crítico (>20) → Amarillo (Moderada) |
| **`PolizasImport`** | 266 → 233 | 5 → 9 | 20 → 6 | Rojo Crítico (20) → Amarillo (Moderada) |
| **`CarteraController`** | 176 → 174 | 6 → 6 | 8 → 8 | Amarillo (Moderada) → Amarillo (Moderada, suma CCN 19→14) |

```mermaid
flowchart LR
    subgraph Antes["ANTES DE LA REFACTORIZACIÓN"]
        A1["PolizaController<br/>Altura: 484 LOC | Ancho: 14 métodos<br/>CCN Máx: 11 (Alta)"]
        A2["ImportPolizasCommand<br/>Altura: 279 LOC | Ancho: 3 métodos<br/>CCN Máx: 25 (Muy Alta)"]
        A3["PolizasImport<br/>Altura: 266 LOC | Ancho: 5 métodos<br/>CCN Máx: 20 (Alta)"]
        A4["CarteraController<br/>Altura: 176 LOC | Ancho: 6 métodos<br/>CCN Suma: 19 (Moderada)"]
    end

    subgraph Despues["DESPUÉS DE LA REFACTORIZACIÓN"]
        D1["PolizaController<br/>Altura: 396 LOC | Ancho: 17 métodos<br/>CCN Máx: 6 (Moderada)"]
        D2["ImportPolizasCommand<br/>Altura: 292 LOC | Ancho: 11 métodos<br/>CCN Máx: 6 (Moderada)"]
        D3["PolizasImport<br/>Altura: 233 LOC | Ancho: 9 métodos<br/>CCN Máx: 6 (Moderada)"]
        D4["CarteraController<br/>Altura: 174 LOC | Ancho: 6 métodos<br/>CCN Suma: 14 (Moderada-Baja)"]
    end

    A1 --> D1
    A2 --> D2
    A3 --> D3
    A4 --> D4

    style A1 fill:#f8d7da,stroke:#c82333,color:#000
    style A2 fill:#f5c6cb,stroke:#721c24,color:#000
    style A3 fill:#f8d7da,stroke:#c82333,color:#000
    style A4 fill:#fff3cd,stroke:#856404,color:#000
    style D1 fill:#d4edda,stroke:#155724,color:#000
    style D2 fill:#d4edda,stroke:#155724,color:#000
    style D3 fill:#d4edda,stroke:#155724,color:#000
    style D4 fill:#d1ecf1,stroke:#0c5460,color:#000
```

---

## 6. Conclusiones sobre la Calidad del Código Fuente

1. La calidad estructural de **Canal360** mejoró de forma medible y verificable: se eliminaron los puntos críticos de complejidad ciclomática superior a 20, se redujo la duplicidad en 3.78 puntos porcentuales y se alcanzó el 100 % de conformidad PSR-12.
2. El desacoplamiento de la validación SOAP y la encapsulación del estado financiero en `Cartera` transformaron módulos que antes eran imposibles de probar de forma aislada en componentes altamente cohesionados y verificables mediante pruebas automatizadas.
3. Queda claramente acotada la deuda técnica restante (`Titulo360Controller::index` con CCN = 11, instalación futura de Larastan para tipado de modelos Eloquent y actualización controlada de dependencias reportadas por `composer audit`).
