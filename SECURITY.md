# Política de seguridad

## Versiones con soporte

Las correcciones de seguridad se aplican a la última versión publicada de la [serie 0.x](https://github.com/seijas1235/fel-gt-php/tags).

## Cómo reportar una vulnerabilidad

**No abra un issue público** para una vulnerabilidad. Repórtela de forma privada usando la función de avisos de
seguridad del repositorio de GitHub (pestaña *Security > Report a vulnerability* de [seijas1235/fel-gt-php](https://github.com/seijas1235/fel-gt-php))
o por correo a **info@techpos.app** o a **g.seijas1305@proton.me**.

Incluya, si es posible:

- versión del paquete, versión de PHP y de Laravel;
- driver afectado (Infile o Digifact) y pasos para reproducir el problema;
- impacto esperado.

Responderemos para confirmar la recepción y acordar la corrección antes de cualquier divulgación pública.

## Qué no debe incluir un reporte

- Credenciales, tokens, contraseñas, llaves de firma o de API, reales.
- XML, JSON, firmas o UUID de documentos tributarios reales.
- NIT, CUI, nombres o correos de contribuyentes reales.

Si necesita mostrar el problema, reprodúzcalo con datos ficticios.

## Responsabilidad de quien integra el paquete

El paquete reduce el riesgo de exponer secretos, pero no lo elimina. Quien lo integra debe:

- guardar las credenciales cifradas (base de datos cifrada o variables de entorno fuera del control de versiones);
- no registrar en logs los secretos, los XML o JSON completos ni los datos de receptores;
- usar credenciales de ambiente de pruebas en pruebas y en desarrollo;
- rotar las credenciales si sospecha que se expusieron.
