## Qué cambia

## Por qué

## Cómo se probó

- [ ] `vendor/bin/phpunit` pasa (las pruebas de integración se omiten sin variables `FEL_GT_INTEGRATION_*`)
- [ ] Pruebas nuevas o actualizadas para el cambio

## Checklist

- [ ] Solo datos ficticios en fixtures, ejemplos y mensajes (sin credenciales, XML/JSON reales ni datos de contribuyentes)
- [ ] Ningún secreto llega a logs, excepciones ni `var_dump`
- [ ] Cambios de catálogos citan la fuente vigente y su fecha
- [ ] Si cambia la API pública, se actualizó README y CHANGELOG
