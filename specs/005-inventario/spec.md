# Evaluación 4: inventario por ubicación y panel administrativo

## Reportes de la demostración

- CUANDO se abra el panel, el menú mostrará los reportes autorizados para el rol. Administrador, químico y bodeguero podrán consultar y exportar dos nuevos reportes con auditoría CSV.
- CUANDO consulten movimientos, verán mermas y traspasos por fecha local (hoy por defecto), producto, lote, origen, destino, unidades, responsable y motivo.
- CUANDO consulten vencimientos, verán lotes con saldo vencidos o que vencen hasta en 30, 60 o 90 días, incluido el límite. Se distinguirá el vencimiento de hoy. Los saldos sin lote no tienen fecha verificable.

## Entrega del piloto

- CUANDO se abra una solicitud a `main` o se actualice `main`, GitHub Actions debe compilar los recursos, ejecutar PHPUnit con PostgreSQL 16 y comprobar el arranque de las imágenes de Docker.
- MIENTRAS el piloto EC2 esté habilitado, solo debe instalar el commit actual de `main` con una ejecución exitosa de CI para ese mismo push. Los PR no despliegan.
- SI falta configuración, falla una migración o `/up` no responde, el despliegue no se marcará como exitoso. Las claves del laboratorio no se guardarán en GitHub.

Alcance autorizado el 17 de diciembre de 2026. Complementa las especificaciones de POS, paneles y reportes. La separación física afecta tanto la consulta de disponibilidad como el cobro y la anulación.

## Requisitos y aceptación

- RF01. CUANDO el administrador clasifique un producto, podrá asignarle una categoría comercial y filtrar el catálogo por ella. La condición de venta y la exigencia de receta se mantienen independientes. Los productos previos siguen visibles sin categoría.
- RF02. CUANDO se acepte una recepción, las unidades ingresarán a bodega. MIENTRAS una recepción controlada esté pendiente no sumará saldo. CUANDO el bodeguero traslade unidades entre bodega y vitrina, el total se conservará. SI faltan unidades, la cantidad no es positiva o el lote venció y se intenta exhibirlo, se rechazará la operación completa.
- RF03. CUANDO se consulte o cobre en caja, se considerará solo la vitrina vigente, priorizando el vencimiento más próximo. CUANDO se anule la venta, se restituirán las unidades a la vitrina y al lote original. Las unidades vencidas seguirán bloqueadas.
- RF04. CUANDO el químico autorice una merma, se descontará una sola vez del origen y del total. Se registrarán producto, lote cuando exista, ubicación, cantidad, motivo, responsable y fecha. SI el saldo es insuficiente, no cambiarán las existencias. El técnico de caja no podrá autorizar mermas.
- RF05. CUANDO el administrador consulte el panel, verá unidades por ubicación, mermas del período y ventas por categoría, con fechas locales, etiquetas y valores explícitos para períodos sin actividad. Las ventas anuladas no sumarán ingresos.

## Migración y consistencia

Conservar `products.stock` como total físico y `stock_receipts.remaining_quantity` como saldo de cada lote. Registrar la parte en bodega por lote y, por separado, la parte en bodega sin lote. Vitrina se obtiene por diferencia. El saldo histórico sin lote equivale al total menos la suma de los lotes. Antes del despliegue, conciliar saldos negativos y confirmar la distribución inicial con un conteo físico. Para la copia de pruebas, asignar el stock anterior a vitrina para conservar su disponibilidad.

Agregar categorías con referencia opcional en productos. Registrar traspasos y mermas con origen, destino cuando corresponda y autor. Bloquear el producto y luego el lote dentro de la misma transacción. Verificar la pertenencia del lote al producto y el saldo al confirmar. No sumar un traspaso como ingreso ni como venta.

## Demostración reproducible

Clasificar un producto de prueba, recibir 100 unidades, trasladar 20, vender 5 y registrar 2 dañadas en bodega. Resultado: 78 en bodega, 15 en vitrina y 93 en total. Intentar vender 16: debe rechazarse sin movimientos. Anular la venta original: quedan 78 y 20. Contrastar el panel con el historial y conservar las capturas en `eva4/evidencias`.
