# Auditoría de páginas · theme_customboost

Recorre las páginas más usadas de Moodle con el tema activo, a 360, 768 y 1280 px, y en cada una comprueba:

| Comprobación | Criterio |
|---|---|
| Desborde horizontal | `scrollWidth` del documento no mayor que el viewport (WCAG 1.4.10). Lista los elementos culpables. |
| Objetivos táctiles | 44 × 44 px en las zonas del tema (cabecera, panel móvil, hoja de acceso, tarjetas, navegación secundaria); 24 × 24 px o separación suficiente en el resto (WCAG 2.5.8). Los enlaces dentro de un texto quedan exentos. |
| Accesibilidad | axe-core con las reglas WCAG 2.0, 2.1 y 2.2 A/AA, contraste incluido. |
| Sin decidir | Elementos sobre los que axe no puede decidir, casi siempre contraste sobre imágenes o degradados. No son fallos ni aprobados: se cuentan aparte y hay que mirarlos a mano. |
| Página y modo | La página cargada es la pedida (sin redirecciones) y su modo de color es el de `--mode`. Si no, la visita cuenta como fallida. |
| Errores | Errores de JavaScript y de consola, y archivos de la página que no se cargan (scripts, estilos, imágenes). |
| Regresión visual | Captura del viewport comparada con `baseline/` en las páginas propias del tema (acceso, área personal, Mis cursos, curso). Diferencia > 0,1 % → imagen `.diff.png`. |

> **Solo para sitios de prueba.** Los datos de demostración crean usuarios con contraseñas conocidas.

## Uso

```bash
cd public/theme/customboost/tests/audit
```

```bash
npm install
```

Datos de demostración (usuarios `ana` y `prof`, seis cursos y un curso con todos los tipos de actividad). También activa la
portada del sitio, que si no redirige al área personal, y desactiva los tours de usuario, que tapan la página:

```bash
php ../fixtures/demo_site.php --confirm
```

Lista de páginas resuelta contra esos datos:

```bash
php pages.php > pages.json
```

Fija el preset del tema y ejecuta la auditoría con el mismo nombre de modo:

```bash
php ../../../../../admin/cli/cfg.php --component=theme_customboost --name=colourpreset --set=dark
```

```bash
AUDIT_PASSWORD_ADMIN='contraseña-del-admin' node audit.mjs --base=http://localhost:8080 --mode=dark
```

Opciones:

| Opción | Efecto |
|---|---|
| `--only=login,dashboard` | Solo esas páginas |
| `--widths=360` | Solo esos anchos |
| `--visual=login,course` | Páginas con regresión visual (`none` para ninguna) |
| `--update-baseline` | Guarda las capturas actuales como referencia |
| `--report=nombre` | Nombre del informe (por defecto `report`), para que una pasada parcial no sobrescriba la completa |

Sin `AUDIT_PASSWORD_ADMIN` se omiten las páginas de administración.

## Hallazgos nuevos y código de salida

`known-core.json` lista los defectos del core ya clasificados en los informes (C-01, C-03…), acotados por página, ancho y
tamaño. Las dos herramientas terminan con código 1 si alguna visita falla o si aparece un hallazgo que no está en esa
lista, y lo imprimen con `NEW`. Con `--mode=boost-…` solo cuentan las visitas fallidas. Añade una entrada únicamente
después de comprobar que Boost tiene el mismo defecto.

## Resultados

`results/<modo>/report.md` (resumen y detalle), `report.json` y las capturas. La carpeta `results/` no se versiona: al cerrar
un informe, copia los `.md` a `reports/<fecha>/` para que sus cifras se puedan comprobar.

## Separar lo que es del tema de lo que es del core

Ejecuta la misma auditoría con Boost (`--mode=boost-light`, cambiando antes el tema del sitio a Boost) y compara los
dos `report.json`. Lo que aparece igual con Boost es del core. Así se clasificó la ronda del
[informe de F1](../../docs/informes/2026-11-18.md).

## Referencias visuales

Las capturas de `baseline/` dependen de la tipografía y el renderizado del sistema, así que son fiables en la misma
máquina en la que se generaron. Regénéralas (`--update-baseline`) al cambiar a propósito el aspecto del tema y revisa
las diferencias antes de hacerlo.

## Condiciones extremas (`stress.mjs`)

Complementa la auditoría con lo que un usuario con baja visión o un móvil girado cambian en la página. Usa el mismo
`pages.json` y los mismos usuarios.

```bash
AUDIT_PASSWORD_ADMIN='contraseña-del-admin' node stress.mjs --base=http://localhost:8080 --mode=light
```

| Condición | Qué simula | Criterio |
|---|---|---|
| `text200` | Móvil de 360 px con el texto del sistema al 200 % (todos los `rem` se duplican) | Sin desborde ni texto cortado (WCAG 1.4.4) |
| `spacing360`, `spacing1280` | Espaciado de texto de WCAG 1.4.12 (interlineado 1,5, letras 0,12 em, palabras 0,16 em, párrafos 2 em) | Sin pérdida de contenido |
| `zoom200` | Pantalla de 1280 × 800 al 200 % de zoom (640 × 400). El 400 % equivale a la pasada de 320 px de `audit.mjs` | Sin desborde (WCAG 1.4.10) |
| `landscape852`, `landscape740` | iPhone y Android compacto en horizontal | Sin desborde; la cabecera fija no ocupa más de una quinta parte de la pantalla |

Informa, por página: desborde horizontal, textos recortados por cualquier caja que los contenga (los acortados con
puntos suspensivos se marcan como `ellipsis` y no cuentan como hallazgo nuevo: comprueba que el texto completo está en otro sitio) y el porcentaje de la altura que ocupa la cabecera. Opciones:
`--only=...` y `--conditions=text200,spacing360`. Resultados en `results/stress-<modo>/`.
