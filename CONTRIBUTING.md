# Cómo contribuir

Consulte el [estado de la librería](docs/ESTADO-Y-LIMITACIONES.md) antes de proponer cambios.

## Reglas básicas

- **Datos ficticios únicamente.** No suba credenciales, tokens, XML o JSON reales, firmas, NIT ni correos de
  contribuyentes reales, ni capturas con datos fiscales. Las fixtures usan NIT y nombres inventados.
- **Todo cambio lleva pruebas.** Las pruebas unitarias y de feature no pueden depender de red ni de credenciales.
- **Las pruebas de integración son opt-in.** No las agregue a la ruta por defecto de CI ni exija secretos en el flujo.
- **Catálogos con fuente.** Un cambio en frases, regímenes, impuestos o tipos de documento debe citar la fuente
  vigente (manual SAT o del certificador) y su fecha.
- **Sin dependencias nuevas** sin discusión previa en un issue.
- **Versión 0.x:** los cambios de API se documentan en el [CHANGELOG](CHANGELOG.md).

## Flujo

1. Abra un issue o comente uno existente para cambios de diseño.
2. Cree una rama desde `main` y haga el cambio con pruebas.
3. Ejecute las pruebas:

   ```bash
   composer install
   php tests/Schema/download-schemas.php --nuc
   vendor/bin/phpunit
   ```

   La descarga del esquema NUC de Digifact es solo local. Antes de publicar una versión, ejecute la suite completa con
   `--nuc`; si Digifact publicó un esquema nuevo, revise las diferencias y actualice la huella SHA-256 en
   `tests/Schema/download-schemas.php`.

4. Abra el pull request con la plantilla. Describa qué cambia, cómo se probó y si afecta a la API pública.

## Estilo

- PHP 8.2+, `declare(strict_types=1)`, DTO `readonly`, dinero con `bcmath` (nunca `float`).
- Mensajes para el usuario en español; identificadores de código en inglés o en el vocabulario ya usado en el paquete.
- Mantenga la separación del núcleo (sin HTTP) y de los drivers (con HTTP).
