# Manual del Gestor Financiero

[Português](MANUAL.md) · [English](MANUAL.en.md)

El manual también está dentro del sistema, en "Manual", en el menú de tu cuenta.

1. [Uso diario](#1-uso-diario)
2. [Usar en el celular](#2-usar-en-el-celular)
3. [Acceso y seguridad](#3-acceso-y-seguridad)
4. [Copia de seguridad](#4-copia-de-seguridad)
5. [Instalar](#5-instalar)
6. [Actualizar](#6-actualizar)
7. [Cuando algo sale mal](#7-cuando-algo-sale-mal)

## 1. Uso diario

### Organizaciones

La organización está por encima de los espacios y funciona como un sistema aparte, con sus personas, espacios, copias y auditoría. Solo el administrador del sistema crea organizaciones, en Administración, y define quién administra cada una. Quien actualizó desde una versión anterior encuentra todo en la organización "Principal", que se puede renombrar.

- **Administrador de la organización:** entra en todos los espacios, crea, cambia y borra espacios, y se ocupa de las personas y las copias. Puede haber más de uno, y tiene que haber al menos uno. No puede eliminar la organización.
- **Miembro:** solo entra en los espacios a los que le dieron acceso.

La misma persona puede estar en varias organizaciones con un solo usuario. En ese caso, elige la organización y después el espacio. La página de la organización está en el menú de la cuenta. Invitar a otras personas es opcional.

### Espacios

Cada espacio tiene sus cuentas, tarjetas y personas. Usa uno para el hogar y otro para el negocio, por ejemplo. Solo quien administra la organización crea espacios, en Espacios > "Crear espacio".

### Primeros pasos

En Cuentas, registra cada cuenta con el saldo de hoy. En Tarjetas, informa el día de cierre y el de vencimiento (basta un apodo, no escribas el número de la tarjeta). Después, registra en Fijos lo que se repite todos los meses y agrega el resto a medida que ocurre.

### Cuentas

Indica el nombre, el tipo, el saldo inicial y su fecha. Solo cuentan en el saldo los movimientos desde esa fecha. Si la cuenta está en negativo, usa el signo menos.

### Mes

Muestra el saldo inicial, las entradas, las salidas y el saldo final (o el previsto, en el mes actual y los siguientes). Una compra con tarjeta cuenta como salida en el mes en que vence el estado de cuenta. Pagar la tarjeta y transferir entre cuentas no son entrada ni salida. Para ver solo una parte, filtra por cuenta, categoría o persona. Lo pendiente tiene el botón "Marcar pagado" (o "Marcar recibido"), y el mes actual avisa lo que quedó sin pagar en los meses anteriores.

### Agregar

Elige gasto, ingreso o transferencia. El importe acepta sumas, como `70+138,50`. Las compras con tarjeta se pueden dividir en cuotas y entran en el estado de cuenta correcto según el día de cierre. Las fechas futuras quedan pendientes hasta que alguien las marque como pagadas. "Guardar y agregar otro" abre el siguiente enseguida.

### Corregir o eliminar

Haz clic en el movimiento, en la pantalla del mes o en el estado de cuenta, cambia lo que necesites y guarda. En una compra en cuotas, elige si el cambio vale solo para esa cuota o también para las siguientes. La fecha, la tarjeta y el mes del estado de cuenta cambian solo en la cuota abierta. Una cuota siguiente que está en un estado de cuenta con algún pago queda como está, y el sistema avisa cuántas quedaron. Cambiar o eliminar una compra de un estado de cuenta que ya tiene un pago pide tu confirmación, con el nombre del estado de cuenta. Una compra nueva en él, o una eliminación deshecha, se guarda directamente, y el sistema avisa cuánto falta pagar o cuánto quedó como crédito.

Para borrarlo, usa "Eliminar movimiento". Si fue sin querer, pulsa "Deshacer", que aparece enseguida. No aparece cuando eliminas también las cuotas siguientes. Si la cuenta se archivó o ahora empieza después del movimiento, el sistema pide corregir la cuenta antes de deshacer.

Si otra persona guarda el mismo movimiento mientras lo editas, el sistema avisa, muestra lo que está guardado y solo lo cambia por tus valores si guardas de nuevo.

### Fijos

Se repiten todos los meses. Al cambiar el importe o el vencimiento, el cambio vale desde la fecha informada y no toca lo ya pagado ni lo editado a mano. Los de cuenta bancaria quedan pendientes hasta que alguien los marque como pagados, y los de tarjeta entran directo en el estado de cuenta. "Terminar" detiene la repetición.

### Tarjetas y estados de cuenta

En Tarjetas, haz clic en el nombre de la tarjeta para abrir el estado de cuenta y usa la barra de meses para ver los otros. Las compras hechas desde el día de cierre van al estado de cuenta siguiente. Al cambiar los días de la tarjeta, las compras que ya existen siguen en el estado de cuenta en que están.

Para pagar, abre el estado de cuenta, elige la cuenta, la fecha y el importe y pulsa "Pagar". La cuenta debe tener la misma moneda que la tarjeta. Puedes pagar solo una parte, y lo que falta sigue abierto. Si el pago o las devoluciones superan las compras, lo que sobra queda como crédito y se descuenta de los próximos estados de cuenta de la misma tarjeta, hasta agotarse. Si te equivocaste, elimina el pago en el mismo estado de cuenta y regístralo de nuevo.

### Vale de alimentación

En Tarjetas, elige "Vale de alimentación", indica el importe mensual y el día del depósito y, si la tarjeta ya tiene saldo, el saldo inicial. El depósito entra solo en el saldo cada mes (el último día, si el mes es más corto), sin necesidad de Cron. Para descontar una compra, registra un gasto y elige el vale: sale del saldo el día de la compra, sin estado de cuenta. Lo que sobra pasa al mes siguiente. Al cambiar el importe o el día, los depósitos ya recibidos quedan como están. Si un depósito llega diferente, corrige solo ese en la pantalla del mes. El vale no hace transferencias ni paga tarjetas, y en la pantalla del mes tiene una tabla propia, fuera de los totales. Los informes lo incluyen, con un aviso de cuánto es. En el resumen del impuesto de Brasil (IRPF) los depósitos no cuentan como ingreso. Para archivarlo, el saldo debe estar en cero, y los depósitos se detienen.

### Categorías

Cada espacio tiene las suyas, separadas en gastos e ingresos. En Categorías puedes crear, renombrar y archivar.

Las categorías estándar (las que vienen con el sistema y las que la importación de planilla crea sola) aparecen en el idioma de cada persona, en todas las pantallas y en los archivos exportados. Las personalizadas se quedan como se escribieron. Renombrar una categoría estándar la vuelve personalizada, y volver al nombre estándar lo deshace.

### Archivar

Una cuenta, billetera, tarjeta, categoría, préstamo o inversión que ya no usas se puede archivar. Desaparece de las listas para elegir, y sus movimientos antiguos se quedan. Las cuentas y billeteras necesitan el saldo en cero, y los fijos activos que usan ese registro se deben terminar o cambiar antes. "Reactivar" lo deshace.

### Préstamos e inversiones

El capital no cuenta como entrada ni salida, solo los intereses. En las inversiones, informa el valor actual de vez en cuando para ver el resultado. En el resumen del IRPF, la inversión aparece por el costo: cada rescate se lleva la parte proporcional, según el último valor informado, así que informa el valor antes de rescatar.

En un préstamo, haz clic en el nombre y usa "Registrar movimiento" en cada pago, indicando cuánto son intereses. Para algo antiguo, elige "No tocar el saldo de las cuentas". El importe prestado solo se puede eliminar después de los pagos que dependen de él, y un pago no puede tener una fecha anterior al dinero que paga.

### Vehículos

En Vehículos, registra cada auto o moto con el nombre, el fabricante, el modelo, la matrícula y la capacidad del tanque. Si tienes más de uno, elige cuál ver en la parte superior de la página.

- **Carga de combustible:** indica la fecha, el odómetro, el combustible y dos de estos valores: litros, precio por litro e importe total. El tercero se calcula al momento. Si cambias el que se calculó, se ajusta el precio por litro; si cambias el propio precio, se ajustan los litros. El precio ya viene completado con el de la última carga del espacio con el mismo combustible, así que basta escribir el total o los litros. Si usaste más de un combustible, abre "Otro combustible en la misma carga" (hasta tres). Marca "Llené el tanque" cuando lo llenes.
- **Mantenimiento:** marca uno o más servicios de la misma factura. El total de la factura es la suma de los importes y se completa mientras escribes. El importe de cada servicio es opcional: si alguno queda sin importe, escribe el total. Para un servicio que no está en la lista, escribe el nombre en "Otro servicio": vale solo en esa factura. Los tipos de la lista son los mismos en todo el sistema, y quien los crea, renombra y archiva es el [administrador del sistema](#administración-del-sistema).
- **Otro gasto:** IPVA (impuesto del vehículo), permiso de circulación, seguro, multa, peaje, estacionamiento u otro nombre que escribas.
- **Odómetro:** usa "Anotar odómetro" para guardar el kilometraje sin gasto. El número debe caber entre los registros anteriores y los posteriores.

**Cuentas:** todo gasto del vehículo aparece en las cuentas con el nombre Vehículos, en la categoría Vehículo, y el detalle queda solo aquí. Se registra en la cuenta o tarjeta que elijas, en cuotas si es con tarjeta, y cuenta una sola vez en el mes y en los informes. Para corregirlo o eliminarlo, abre el registro del vehículo (al hacer clic en el movimiento, en la pantalla del mes, llegas a él). Si el cambio afecta una cuota de un estado de cuenta que ya tiene un pago, el sistema muestra cuáles son y pide tu confirmación antes de guardar o eliminar. Un registro nuevo, o una eliminación deshecha, se guarda directamente, con un aviso de lo que falta pagar en el estado de cuenta. Marca "No registrar en las cuentas" para un gasto antiguo o que ya registraste de otra forma.

**Promedio:** se calcula entre dos tanques llenos, dividiendo los kilómetros por los litros que entraron después del primero. Las cargas parciales suman en el tramo. Si olvidaste registrar una carga, márcalo en la siguiente: solo ese tramo queda sin promedio. El promedio de cada combustible usa solo los tramos en los que al menos el 95% de lo consumido era de ese combustible, según lo que había en el tanque. Por eso, después de cambiar de combustible, el primer tramo suele quedar fuera.

**Costo por km:** en el resumen del año, es la suma de todos los gastos dividida por los kilómetros recorridos. "Combustible por km", arriba, cuenta solo el combustible.

**Etanol o gasolina:** cuando el vehículo tiene el promedio de los dos, la página muestra cuánto rinde el etanol frente a la gasolina en él y dice cuál conviene con los últimos precios que pagaste.

**Gráficos:** en "A lo largo del tiempo", mira por mes el gasto en combustible, todos los gastos, el consumo y el precio por litro de cada combustible, en los últimos 12 o 24 meses o desde el principio (por año cuando son más de tres años). Pasa el cursor o toca el gráfico para leer los valores.

**PDF:** "Descargar PDF" lleva los promedios, los gráficos, los recordatorios y los registros del año elegido. Con "Todos", va el historial completo.

**Recordatorios:** en "Crear recordatorio", elige el servicio e indica la fecha, el odómetro o ambos (vale lo que llegue primero). Se puede repetir cada tantos meses o kilómetros. El aviso aparece 15 días o 500 km antes, siempre que alguien del espacio entra en el sistema, y pasa a "Mantenimiento atrasado" después del día o del kilometraje. "Registrar mantenimiento", en el propio aviso, abre el registro de ese vehículo con el servicio marcado. Al guardar, el recordatorio termina o pasa a la próxima vez. Quienes pueden registrar en el espacio también reciben un correo cuando el mantenimiento se acerca y otro si se atrasa, si el [correo](#correo-opcional) está configurado. El aviso por kilometraje depende de los odómetros que registras.

### Informes

Filtra por período, tipo, categoría, cuenta, persona o texto y descarga en CSV o PDF. El resumen para el impuesto de Brasil (IRPF) usa solo los ingresos y gastos en reales, cuenta las compras de la tarjeta después de pagar por completo el estado de cuenta, muestra sin conversión los bienes en otra moneda y trae las criptomonedas por el costo en reales, con el código del grupo 08. Es solo una ayuda: valen los certificados de ingresos y los recibos.

También tienen "Descargar PDF": el mes (con los filtros elegidos), la factura de la tarjeta, los préstamos y las inversiones (la lista y cada uno), el costo y las ventas de criptomonedas, los vehículos, el registro de cambios del espacio y la auditoría de la organización.

### Monedas

La moneda elegida en Idioma, moneda y apariencia vale para las cuentas, billeteras, tarjetas, préstamos e inversiones que crees desde ese momento. Lo que ya existe sigue en la moneda en que se creó, que no cambia. Cada movimiento sigue la moneda de su cuenta o tarjeta. El sistema no convierte importes ni suma monedas diferentes: el mes destaca tu moneda y muestra las otras en una tabla, y el informe es de una moneda por vez.

### Transferir entre monedas

Indica el importe que sale y el que entra, ya convertido por ti. Por ejemplo, salen R$ 1.000,00 y entran BTC 0,002.

### Billeteras

Sirven para dinero en efectivo o criptomonedas y reciben movimientos y transferencias como las cuentas. Con la casilla "Es una billetera de criptomoneda" marcada, elige una de las diez de la lista. Sin marcar, la billetera usa tu moneda. El tipo y la moneda no cambian después: si te equivocas, crea otra y archiva la incorrecta (con el saldo en cero). Los importes en cripto aceptan hasta 8 decimales.

### Costo de las criptomonedas

Para el impuesto de Brasil, indica en reales el costo de lo que entra en las billeteras de cripto, con las comisiones de la compra. Una compra pagada con una cuenta en reales ya usa el importe que salió, y puedes cambiarlo. En compras con otra moneda, cambios por otra cripto o cobros, escribe cuánto valía en reales ese día. El campo puede quedar vacío y completarse después: en Billeteras, haz clic en el costo para ver cada movimiento y lo que falta. El sistema usa el costo medio de cada criptomoneda, reuniendo las billeteras del espacio. Las ventas, los gastos y las comisiones en cripto llevan la parte proporcional; pasar entre billeteras de la misma cripto no cambia nada. No calcula el impuesto sobre la ganancia al vender o cambiar.

### Cotización de las criptomonedas

En Billeteras, cada billetera de cripto muestra el valor actual en tu moneda. El sistema busca la cotización cuando alguien abre la página y la guardada tiene más de una hora, y muestra su fecha y hora. Si el servicio no responde, sigue valiendo la última. Los precios vienen de Kraken y el tipo de cambio, de Coinbase. El servidor solo pide la lista de precios: no se envía ningún dato tuyo. Seis monedas no tienen tipo de cambio en ese servicio (KPW, SLE, STN, VED, XCG y ZWG), y para ellas el valor aparece en dólares. La cotización no cambia costos ni movimientos.

### Ventas de cripto en el mes

En Billeteras > Ver ventas por mes, el sistema suma en reales lo que salió por venta, cambio o pago y lo compara con el límite de exención de Brasil, de R$ 35.000,00 por mes. La venta a una cuenta en reales usa el importe que entró, y el cambio usa el costo de la cripto que entró. En las otras salidas, escribe el valor en reales de ese día (cero para una comisión de red). El límite es por persona y no vale para plataformas en el exterior.

### Personas

El lector solo consulta. El editor también agrega y cambia movimientos. El administrador del espacio también invita personas, importa planillas y hace copias de seguridad. Invitar o ascender a un administrador pide tu contraseña. Para salir de un espacio, abre Personas y pulsa "Salir del espacio".

Quien administra la organización entra en todos sus espacios, y su rol solo cambia en la página de la organización. Para las demás personas, en Personas, elige a alguien de la organización en "Dar acceso" o invita por correo.

### Invitaciones

El enlace va solo al correo invitado y vale 7 días, mientras quien invitó administre el espacio o la organización. Quien ya tiene cuenta también encuentra la invitación en Espacios, sin necesitar el enlace. La invitación a un espacio también pone a la persona en su organización. Si el correo no sale, el administrador del sistema genera el enlace en Administración > Invitaciones sin correo.

### Historial de cambios

En Personas > Historial de cambios, quien administra el espacio ve qué hizo cada persona en él y cuándo. Los detalles quedan en el idioma de quien hizo la acción.

### Auditoría de la organización

En la página de la organización, pulsa "Auditoría". Reúne los registros de todos los espacios, de las personas y de las copias. Quien administra la organización ve todo. El administrador del sistema ve la auditoría de todas las organizaciones, pero en lugar de importes y descripciones de movimientos aparece "dato financiero". Los accesos, las contraseñas y los ajustes generales están en la auditoría del sistema, en Administración.

Cada registro lleva un código calculado con su contenido, el código del registro anterior y una clave que solo existe en `app/config/config.php`. La página rehace las cuentas cada vez que se abre. Si alguien cambia, borra, agrega o reordena un registro en la base, muestra en qué punto ocurrió. El sistema guarda una copia del último código en `app/storage/auditoria`, para notar también si se borran los registros más nuevos.

- **Lo que la cadena no impide:** quien tiene acceso a la base y también a los archivos del servidor puede rehacer la cadena entera. Para notarlo, guarda el sello fuera del servidor.
- **Sello:** es el código del último registro. Cópialo en la página de auditoría o recíbelo por correo todas las semanas (solo lo recibe quien administra la organización, y se puede desactivar en su página). El botón "Enviar ahora", en la misma página, envía el correo al momento solo a ti, para probar. Si ya hay sello de tiempo, el archivo del más nuevo va adjunto, con el código que firmó. Para comprobarlo, pega el sello en "Comprobar un sello". Si algo anterior a él cambió, no coincide.
- **Sello de tiempo:** una vez al día, el sistema envía a DigiCert, un servicio externo, un resumen del sello de cada auditoría que cambió, y lo recibe firmado con la fecha. No se envía ningún nombre, importe ni descripción. Así, quien rehaga la cadena no consigue un sello de tiempo con fecha antigua. La página muestra el más nuevo y el más antiguo, y en "Ver los sellos de tiempo" compruebas y descargas cada uno. Quien controla el servidor puede borrarlos, así que guarda fuera los que llegan en el correo semanal del sello o descarga algunos. El administrador del sistema lo activa y desactiva en Administración > Sello de tiempo de la auditoría.
- **Comprobar un sello de tiempo guardado:** primero pega en "Comprobar un sello" el código que vino con él. Para comprobar la firma sin depender del sistema, usa el programa OpenSSL. Guarda el código en `selo.txt`, sin espacios ni líneas de más, copia el archivo `app/certs/digicert-trusted-root-g4.pem` a la misma carpeta y ejecuta `openssl ts -verify -data selo.txt -in carimbo-2-45.tst -token_in -CAfile digicert-trusted-root-g4.pem`, con el nombre de tu archivo. La respuesta correcta es "Verification: OK".
- **Filtros y CSV:** filtra por persona, espacio y período, y descarga el resultado en CSV. El archivo trae el código de cada registro y sigue la misma regla de la pantalla: quien no ve los datos financieros tampoco los recibe en el archivo.
- **Registros antiguos:** los que ya existían al instalar la versión 0.12.0 entraron en la cadena como estaban. La página muestra cuántos son y desde cuándo vale la garantía.

### Importar planilla

En el espacio, abre Personas > Importar planilla (solo administradores). El archivo va a una vista previa y no se guarda nada hasta que pulses Importar. En la misma página está "Deshacer importación", que borra todo lo que vino de la planilla, incluso lo que corregiste después. Un movimiento fijo que pasaste a otra cuenta se queda, como un movimiento normal.

### Borrar un espacio

Quien administra la organización puede borrarlo, en la página Personas del espacio, en "Borrar este espacio". La pantalla muestra quién pierde el acceso y pide tu contraseña y la frase "confirmo que quiero borrar el espacio" seguida del nombre. Los movimientos y las copias automáticas de ese espacio desaparecen. La auditoría de la organización sigue, sin sus detalles financieros, que no vuelven ni con la restauración.

Antes, el sistema guarda una última copia en `app/storage/backups` y prueba a restaurarla. Si algo falla, no se borra nada. En un espacio con muchos movimientos, esto puede tardar cerca de un minuto. Esa copia aparece en Espacios > "Restaurar una copia de seguridad", para quien administra la organización y para el administrador del sistema. Solo el administrador del sistema puede eliminarla, con la contraseña y una frase, y no se puede deshacer. Si el espacio se restaura, vuelve a las personas que participaban y siguen en la organización, con los mismos roles.

### Suspender o eliminar una organización

Solo lo hace el administrador del sistema, en la página de la organización. Las dos acciones piden la contraseña.

- **Suspender:** nadie abre los espacios, las copias automáticas se detienen y las invitaciones no valen. Los datos se conservan, y "Reactivar organización" devuelve todo como estaba.
- **Eliminar:** pide también una frase y borra todos los espacios. Antes, el sistema guarda en `app/storage/backups` una copia de toda la organización y, si falla, no se borra nada.

En Administración > Organizaciones eliminadas restauras la organización, con los mismos espacios, personas y roles, o eliminas su copia para siempre. Restaurar no da acceso a quien no lo tenía. Si un espacio tiene contraseña en las copias, vuelve como espacio borrado, y quien administra la organización lo restaura con la contraseña. La auditoría de la organización eliminada sigue en Administración. La copia de la organización solo se puede restaurar en esta instalación.

### Idioma, moneda y apariencia

Cada persona elige el idioma (portugués, inglés o español), la moneda, el color y el fondo claro u oscuro. Al cambiar el idioma, la moneda cambia también: real en portugués, dólar estadounidense en inglés y, en español, la eliges en la lista. Después, cualquier moneda funciona con cualquier idioma. En todos los temas, los ingresos van en azul, los gastos en rojo y las inversiones en turquesa.

- Lo que escribiste no se traduce, y los importes de cada cuenta siguen en su moneda.
- En inglés, los importes usan punto decimal (`1,234.56`) y el CSV sale separado por comas.

### Manual y Acerca de

El enlace "Ayuda", arriba en las pantallas, abre el manual en otra pestaña, en el tema de esa pantalla. El menú de tu cuenta tiene este manual y la pantalla Acerca de, con la versión instalada, la autoría, la licencia y las bibliotecas utilizadas.

## 2. Usar en el celular

El sistema funciona en el navegador del celular y se puede instalar en la pantalla de inicio, sin tienda de aplicaciones.

- **Android (Chrome):** abre el sistema, toca el menú del navegador (tres puntos) y "Agregar a la pantalla principal" o "Instalar app".
- **iPhone (Safari):** abre el sistema, toca Compartir y "Agregar a Inicio".
- **Computadora (Chrome o Edge):** usa el ícono de instalar en la barra de direcciones.

En el celular, los accesos Mes, Agregar, Tarjetas e Informes están abajo, y lo demás está en "Menú". En el campo del importe, el botón "+" ayuda a sumar, porque el teclado numérico no tiene ese signo.

El sistema necesita internet. Ninguna pantalla y ningún dato financiero quedan guardados en el dispositivo. Sin conexión, solo aparece un aviso.

## 3. Acceso y seguridad

### Entrar

El acceso pide la contraseña y el código de seis números de la aplicación autenticadora. Sin el celular, escribe un código de recuperación en su lugar. Cada uno funciona una vez.

Si olvidas la contraseña, pulsa "Olvidé mi contraseña" en la pantalla de entrada. El enlace llega por correo y vale 1 hora. Solo funciona si el envío de correo está configurado.

### Contraseña y códigos de recuperación

En Seguridad cambias la contraseña (al menos 12 caracteres) y generas nuevos códigos de recuperación. Las dos acciones piden la contraseña actual y un código de la aplicación. Cambiar la contraseña cierra las otras sesiones, y generar códigos nuevos cancela los anteriores. Con el [correo](#correo-opcional) configurado, el sistema te avisa cuando la contraseña cambia o cuando la verificación en dos pasos se desactiva desde el hosting. La misma pantalla muestra las sesiones abiertas y la actividad reciente de tu cuenta.

En la misma pantalla cambias el correo de la cuenta, con la contraseña actual y un código de la aplicación. El sistema envía un enlace a la dirección nueva, que vale 1 hora y hay que abrir con tu cuenta conectada. El cambio solo ocurre después de esa confirmación, cierra las otras sesiones y avisa a la dirección antigua. Depende de que el [correo](#correo-opcional) esté configurado.

### Sesiones

Hay dos tipos de sesión. El **administrador del sistema** es quien lo instaló. Los **usuarios** son todas las demás personas, incluso quien administra una organización o un espacio.

- **Usuarios:** la sesión dura el plazo definido en Administración > Sesión de los usuarios (8 horas por defecto, 42 días como máximo) y continúa después de cerrar el sistema o la app del celular. En una computadora que usan otras personas, pulsa "Cerrar sesión" al terminar.
- **Administrador del sistema:** la sesión dura 8 horas, con o sin uso, y termina al cerrar la última pestaña. Con dos pestañas abiertas, cerrar una mantiene la otra. Ir a otro sitio en la misma pestaña también la termina, después de unos 30 segundos. En el celular, cambiar de aplicación no la cierra, pero cerrar la app en la lista de recientes sí. El iPhone también puede cerrar por su cuenta una app que quedó en segundo plano.
- Cuando faltan 10 minutos para el final de cualquier sesión, aparece un aviso con el botón "Renovar por 2 horas". Vuelve 10 minutos antes del final de cada renovación. Las renovaciones suman como máximo 24 horas más allá del plazo de la sesión, y después hay que volver a entrar. Renovar no borra lo que estás escribiendo.
- Si alguien pierde el celular, el administrador del sistema abre Administración > Usuarios del sistema y pulsa "Cerrar sesiones".
- Si el navegador falla o el dispositivo se apaga de repente, usa Seguridad > "Cerrar las otras sesiones".
- El navegador necesita JavaScript activo.
- `app/config/config.php` guarda la contraseña de la base y la clave que protege el autenticador. No publiques ni envíes ese archivo. Sin él, una copia de la base no restaura los accesos.

### Administración del sistema

La pantalla Administración solo aparece para quien instaló el sistema. Allí están las [organizaciones](#organizaciones) y la auditoría del sistema, la [duración de la sesión](#sesiones) de los usuarios, cuántas [copias automáticas](#automática) guardar y su programación, las [invitaciones](#invitaciones) sin correo, los tipos de servicio de los [vehículos](#vehículos) y los usuarios del sistema.

Administrar el sistema no da acceso a los datos financieros. Para entrar en una organización, el administrador del sistema tiene que ser agregado a ella. Puede agregarse él mismo, con su contraseña, y eso queda en la auditoría de la organización, a la vista de quien la administra.

En "Usuarios del sistema", el administrador del sistema elimina la cuenta de una persona, con su contraseña y una frase. La persona sale de todas las organizaciones y espacios al instante, y esto no tiene vuelta atrás. Los movimientos quedan, sin responsable. El nombre en la auditoría y el correo en las copias ya hechas también quedan: la auditoría está encadenada y no se puede modificar, y las copias desaparecen a medida que se reemplazan o eliminan. Quien es el único administrador de una organización solo se puede eliminar después de que otra persona asuma.

## 4. Copia de seguridad

### Automática

Quien administra la organización elige la frecuencia de cada espacio en su página: desactivada, todos los días, todas las semanas (por defecto) o todos los meses. El sistema guarda las 10 más recientes de cada espacio, y el administrador del sistema puede cambiar ese número (de 1 a 60) en Administración > Copia automática. Bajar el número elimina al instante las copias que lo superan, en todas las organizaciones. Por eso pide la contraseña y queda en la auditoría del sistema.

La copia se hace en el primer acceso después del plazo. Si nadie entra, no pasa nada. Para hacerla aunque no haya accesos, prográmala en cPanel:

1. En Administración > Programación en cPanel, pulsa "Copiar comando".
2. En cPanel, abre "Cron Jobs" y elige "Once Per Day".
3. Pega el comando y guarda. Al día siguiente, el panel muestra cuándo se ejecutó.

El comando lleva una clave, que solo sirve para iniciar estas tareas. Hasta la versión 0.14.2 iba en la dirección, que el hosting guarda en los registros de acceso. Una programación antigua sigue funcionando, pero es mejor cambiarla: pulsa "Generar clave nueva", copia el comando de nuevo y sustitúyelo en cPanel. La clave anterior deja de valer al instante.

Los archivos están en `app/storage/backups`, cerrada para la web. Quien administra el espacio los descarga en Personas > Hacer copia de seguridad. Descargar pide tu contraseña de acceso. Están en el mismo hosting del sistema, así que no protegen contra la pérdida de la cuenta: descarga uno de vez en cuando y guárdalo en otro lugar.

### Contraseña de las automáticas (opcional)

En Personas > Hacer copia de seguridad, quien administra el espacio define una contraseña para sus copias automáticas. Vale también para la última copia, hecha si el espacio se borra. El sistema no guarda esa contraseña: **si la olvidas, nadie puede abrir las copias hechas con ella**. Anótala en un lugar seguro. Al definirla, eliges si las copias ya guardadas sin contraseña también pasan a tenerla. Cambiar la contraseña vale para las próximas, y cada archivo antiguo sigue abriéndose con la contraseña de su época.

### Manual

En el espacio, abre Personas > Hacer copia de seguridad (solo administradores), escribe tu contraseña de acceso, elige una contraseña para el archivo (opcional, pero recomendada) y guarda el archivo fuera del hosting. Cada archivo es de un espacio: si usas varios, descarga uno de cada uno. El sistema avisa cuando pasan 30 días sin ninguna copia, ni automática.

### Restaurar

Abre Espacios > "Restaurar una copia de seguridad" (solo quien administra la organización). La pantalla muestra las copias guardadas en el servidor de los espacios de la organización y también acepta un archivo del ordenador. Elige una, escribe tu contraseña de acceso y escribe "restaurar copia" para confirmar. Si la copia tiene contraseña, la pantalla también la pide. La copia se convierte en un espacio nuevo, con "_restaurado" al final del nombre, y nada de lo que existe cambia. Vuelve a dar acceso a las otras personas. El archivo también funciona en otra instalación. Una copia con contraseña deja el espacio nuevo con la misma contraseña en las copias automáticas. Una copia abierta, guardada en el servidor, sigue la contraseña actual del espacio de donde salió. La frecuencia de las automáticas también se mantiene.

### Copiar el sistema entero

Para guardar todo de una vez, con accesos y auditoría, copia la base en cPanel ("Copia de seguridad") junto con el archivo `app/config/config.php`. Sin ese archivo, los accesos no vuelven y la auditoría no coincide. Si algún día restauras esa copia de la base, mira [La auditoría no coincide](#la-auditoría-no-coincide).

## 5. Instalar

Necesitas PHP 8.4 o más nuevo, MariaDB 12.3.2 o más nuevo y HTTPS activo en el dominio. Nada aquí usa SSH ni línea de comandos.

### PHP

En cPanel, abre "MultiPHP Manager" o "Select PHP Version" y elige 8.4 o más nuevo. Deja activas las extensiones `pdo_mysql` y `openssl`. Se recomienda `mbstring`; sin ella, el sistema usa un reemplazo, que necesita `iconv`. Para importar planillas, activa también `xmlreader` (en algunos servidores aparece solo como `xml`).

### Base de datos

Abre "Bases de datos MySQL" (se llama así aunque el servidor sea MariaDB).

1. Crea una base vacía.
2. Crea un usuario con una contraseña generada por cPanel.
3. Agrega el usuario a la base con "Todos los privilegios".
4. Anota los tres datos completos, con el prefijo de tu cuenta (por ejemplo, `cuenta_finanzas`).

### Archivos

Hay dos caminos. Elige uno.

- **ZIP:** en el Administrador de archivos, entra en `public_html`, sube el ZIP y usa "Extraer". Eso crea la carpeta `public_html/financeiro`, que puedes renombrar antes de instalar. Borra el ZIP del servidor después de extraerlo.
- **Git de cPanel:** abre "Git Version Control" y haz clic en "Create". Deja "Clone a Repository" activado, escribe `https://github.com/ljbernardi/webfinance.git` en "Clone URL" y `public_html/financeiro` en "Repository Path". La carpeta debe estar vacía o no existir. Por este camino el repositorio tiene que ser público, porque cPanel solo clona uno privado con una clave configurada por SSH.

### Instalador

Abre `https://tudominio/financeiro/?idioma=es`, copia la clave que está en `app/storage/chave-instalacao.php` y completa el formulario. Al terminar, el instalador se bloquea. En el primer acceso, activa la aplicación autenticadora y guarda los códigos de recuperación.

### Correo (opcional)

Sin él, la recuperación de contraseña queda desactivada y el sistema no entrega invitaciones: quien administra el sistema genera el enlace en Administración > Invitaciones sin correo y lo entrega. Para configurarlo después de instalar, edita `app/config/config.php` y cambia la parte `'smtp'` por:

```php
'smtp' => ['host' => 'mail.tudominio.com', 'port' => 465, 'security' => 'ssl',
           'user' => 'cuenta@tudominio.com', 'pass' => 'contraseña', 'from' => 'cuenta@tudominio.com'],
```

### Nginx y otros servidores

En Apache y LiteSpeed, que son los de cPanel, el archivo `.htaccess` cierra las carpetas internas para la web. Nginx ignora ese archivo. En él, agrega estas líneas antes del bloque que pasa los archivos `.php` a PHP, con la ruta de tu instalación, y recarga el servidor:

```nginx
location ~ ^/financeiro/(app|tests|tools)(/|$) { deny all; }
location ~ ^/financeiro/(.*/)?(\.|error_log$|[^/]*\.(md|json|lock|sql|log|txt|dist)$) { deny all; }
```

El instalador y la pantalla Administración muestran un aviso si la carpeta `app` está abierta.

### Detrás de un proxy o CDN (opcional)

Si el sitio pasa por un proxy (Cloudflare, por ejemplo), el sistema ve la dirección del proxy en lugar de la de cada persona, y los límites de intentos de acceso valen para todos juntos. Indica en `app/config/config.php` las direcciones o los rangos del proxy, y solo los suyos:

```php
'proxy' => ['10.0.0.5', '173.245.48.0/20'],
```

Con esta clave definida, el aviso de conexión segura (`X-Forwarded-Proto`) también vale solo si viene de una de estas direcciones. Si falta alguna, el navegador queda en una redirección sin fin: completa la lista o quita la clave.

## 6. Actualizar

Antes de cualquier actualización, haz una copia de la base de datos (cPanel > "Backup") y de la carpeta `app/config`. Tu configuración, los registros y los backups automáticos se quedan donde están, porque ni el ZIP ni Git los tocan.

### Con el Git de cPanel

1. En "Git Version Control", haz clic en "Manage" en el repositorio.
2. En la pestaña "Pull or Deploy", haz clic en "Update from Remote". No hace falta usar "Deploy HEAD Commit".
3. Abre el sistema. La base de datos se actualiza sola en el primer acceso.

No edites los archivos del sistema en el servidor, o Git puede rechazar la actualización. `app/config/config.php` sí se puede editar.

### Con el ZIP

1. Sube el ZIP nuevo a la carpeta que contiene `financeiro` (en general `public_html`) y extráelo encima, aceptando reemplazar los archivos. Si renombraste la carpeta, extráelo en otro lugar y copia el contenido.
2. Abre el sistema. La base de datos se actualiza sola en el primer acceso.
3. Borra el ZIP del servidor.

### Pasar del ZIP a Git sin perder datos

1. Haz la copia de la base de datos y de `app/config`, como arriba.
2. En el Administrador de archivos, mueve la carpeta `financeiro` fuera de `public_html` y cámbiale el nombre a `financeiro-antigo`.
3. Clona el repositorio en `public_html/financeiro`, la misma dirección de antes, como en [Instalar](#5-instalar). No rellenes el instalador.
4. Copia de `financeiro-antigo` a la carpeta nueva el archivo `app/config/config.php` y, si existen, las carpetas `app/storage/backups`, `app/storage/auditoria` y `app/storage/logs`.
5. Abre el sistema y entra con el mismo usuario. Cuando todo esté bien, borra `financeiro-antigo`.

## 7. Cuando algo sale mal

### Perdí el celular y los códigos de recuperación

En el Administrador de archivos, crea el archivo `app/storage/redefinir-2fa.txt` solo con el correo de la cuenta. Entra con tu contraseña: el sistema borra el archivo y pide activar el autenticador de nuevo.

### "Arquivos incompletos" (archivos incompletos)

Falta la carpeta `app/vendor`. Con el Git de cPanel, haz clic en "Update from Remote" (desde la versión 0.7.1 viene en el repositorio). Con el ZIP, sube y extrae el archivo completo otra vez.

### El sistema dejó de funcionar al cambiar la versión de PHP, o aparece "Faltam extensões do PHP" (faltan extensiones de PHP)

Cada versión tiene su propia lista de extensiones. En cPanel, en "Select PHP Version", activa en la versión nueva `pdo_mysql` y `openssl` (y `xmlreader`, para importar planillas). Si esa pantalla no existe, o si la extensión ya aparece activa, pídelo al soporte del hosting.

### El instalador aparece en un sistema que ya funcionaba

Falta el archivo `app/config/config.php`. Cópialo de la carpeta antigua o de tu copia, y no instales de nuevo.

### La auditoría no coincide

La página muestra el número del registro en el que la cadena deja de coincidir. Compáralo con los sellos guardados: uno que coincide garantiza los registros hasta su número.

- **Si la base se restauró de una copia antigua:** el aviso es esperado, porque los registros hechos después de la copia desaparecieron. En el Administrador de archivos, borra la carpeta `app/storage/auditoria`. El sistema la crea de nuevo en el próximo registro.
- **Si se cambió el archivo de configuración (config.php):** la clave es otra, y nada más coincide. Vuelve a poner el archivo original.
- **Si no ocurrió ninguna de las dos cosas:** alguien tocó la base. Cambia su contraseña y la del hosting, y mira quién tiene acceso.

### Apareció un código de error

Busca el código en los archivos de `app/storage/logs`.

### El código del autenticador no funciona

Revisa que el reloj del celular esté en hora automática.
