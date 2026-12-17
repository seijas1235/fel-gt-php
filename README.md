# techpos/fel-gt

Paquete Laravel para **facturación electrónica de Guatemala (FEL / DTE de la SAT)**:
un núcleo común y dos drivers seleccionables, **Infile** y **Digifact**.

**Estado: en diseño.** Aún no hay código de drivers. Ver [docs/SPEC.md](docs/SPEC.md).

## Objetivo

- Una sola API para emitir, anular y consultar DTE sin importar el certificador.
- Multiemisor: las credenciales y datos del emisor se pasan por llamada o por resolver; nada es global.
- Sin base de datos propia: quien lo usa decide cómo persistir.

## Agradecimientos

Este diseño se apoya en la lógica de proyectos MIT de la comunidad: schoolaid/fel,
rodmarzavala/infile-php, aalonzolu/digifact y waguilar33/kakaw. Detalle en [NOTICE](NOTICE).

## Advertencia

El paquete **no incluye credenciales** de ningún certificador ni datos fiscales reales. Nunca las
subas al repositorio, a logs ni a ejemplos. La certificación real depende de tu contrato con el
certificador y de las normas vigentes de la SAT.

Licencia MIT.