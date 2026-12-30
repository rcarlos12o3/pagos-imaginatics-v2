/**
 * Imagen de la orden de pago que se envía por WhatsApp.
 * Las cuentas llegan de config/cobranza.php en window.CUENTAS_PAGO, por moneda.
 */
const ORDEN_PAGO = {
    ANCHO: 1080,
    ALTO: 1350,
    MARGEN: 70,
    FUENTE: 'Arial, Helvetica, sans-serif',
    AZUL: '#2e84c2',
    NARANJA: '#f39325',
    ROJO: '#c81e1e',
    TEXTO: '#1f2937',
    GRIS: '#6b7280',
};

function convertirFechaATexto(fecha) {
    const meses = [
        'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio',
        'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre',
    ];
    const [dia, mes, anio] = fecha.split('/').map(Number);
    return `${dia} de ${meses[mes - 1]} de ${anio}`;
}

// Cada imagen se pide una sola vez aunque se generen muchas órdenes.
// Si falta o demora más de 5 segundos, la orden sale sin ella.
const imagenesOrden = {};
function cargarImagenOrden(src) {
    return imagenesOrden[src] ??= new Promise((resolve) => {
        const img = new Image();
        const fallo = () => {
            delete imagenesOrden[src];
            resolve(null);
        };
        const espera = setTimeout(fallo, 5000);
        img.onload = () => { clearTimeout(espera); resolve(img); };
        img.onerror = () => { clearTimeout(espera); fallo(); };
        img.src = src;
    });
}

// Dibuja sin deformar dentro de la caja; alinear: 0 izquierda, 1 derecha
function dibujarContenida(ctx, img, x, y, ancho, alto, alinear = 0) {
    if (!img) return;
    const escala = Math.min(ancho / img.width, alto / img.height);
    const w = img.width * escala;
    const h = img.height * escala;
    ctx.drawImage(img, x + (ancho - w) * alinear, y + (alto - h) / 2, w, h);
}

function cajaRedondeada(ctx, x, y, ancho, alto, radio, color) {
    ctx.fillStyle = color;
    ctx.beginPath();
    ctx.roundRect(x, y, ancho, alto, radio);
    ctx.fill();
}

function partirEnLineas(ctx, texto, ancho) {
    const lineas = [];
    let linea = '';
    for (const palabra of texto.trim().split(/\s+/)) {
        const prueba = linea ? `${linea} ${palabra}` : palabra;
        if (linea && ctx.measureText(prueba).width > ancho) {
            lineas.push(linea);
            linea = palabra;
        } else {
            linea = prueba;
        }
    }
    lineas.push(linea);
    return lineas;
}

// Baja el tamaño de letra hasta que el texto entre en el ancho y las líneas dadas
function ajustarTexto(ctx, texto, ancho, maxLineas, tamano, minimo) {
    const { FUENTE } = ORDEN_PAGO;
    let lineas;
    for (; ; tamano -= 2) {
        ctx.font = `bold ${tamano}px ${FUENTE}`;
        lineas = partirEnLineas(ctx, texto, ancho);
        const entra = lineas.length <= maxLineas && lineas.every((l) => ctx.measureText(l).width <= ancho);
        if (entra || tamano <= minimo) return { lineas, tamano };
    }
}

async function generarCanvasOrdenPago(servicio) {
    const { ANCHO, ALTO, MARGEN, FUENTE, AZUL, NARANJA, ROJO, TEXTO, GRIS } = ORDEN_PAGO;
    const cuentas = window.CUENTAS_PAGO?.[servicio.moneda || 'PEN'] || [];
    if (!cuentas.length) throw new Error(`No hay cuentas de pago configuradas en ${servicio.moneda}`);

    const [logo, mascota, ...logosPorCuenta] = await Promise.all([
        cargarImagenOrden('/img/marca/logo.png'),
        cargarImagenOrden('/mascota.png'),
        ...cuentas.map((c) => Promise.all((c.logos || []).map(cargarImagenOrden))),
    ]);

    const canvas = document.createElement('canvas');
    canvas.width = ANCHO;
    canvas.height = ALTO;
    const ctx = canvas.getContext('2d');
    const util = ANCHO - MARGEN * 2;
    const centro = ANCHO / 2;

    ctx.textBaseline = 'alphabetic';
    ctx.fillStyle = '#ffffff';
    ctx.fillRect(0, 0, ANCHO, ALTO);

    // Cabecera
    ctx.fillStyle = AZUL;
    ctx.fillRect(0, 0, ANCHO, 14);
    ctx.fillStyle = NARANJA;
    ctx.fillRect(ANCHO - 260, 0, 260, 14);
    dibujarContenida(ctx, logo, MARGEN, 48, 240, 150);
    dibujarContenida(ctx, mascota, ANCHO - MARGEN - 140, 38, 140, 170, 1);
    ctx.textAlign = 'center';
    ctx.fillStyle = TEXTO;
    ctx.font = `bold 50px ${FUENTE}`;
    ctx.fillText('Orden de pago', centro + 30, 140);

    // Cliente
    ctx.textAlign = 'left';
    ctx.fillStyle = TEXTO;
    const nombre = ajustarTexto(ctx, servicio.empresa, util, 2, 44, 24);
    let y = 285;
    nombre.lineas.forEach((linea) => {
        ctx.fillText(linea, MARGEN, y);
        y += nombre.tamano * 1.2;
    });
    ctx.fillStyle = GRIS;
    ctx.font = `32px ${FUENTE}`;
    ctx.fillText(`RUC ${servicio.ruc}`, MARGEN, y + 4);

    // Monto y vencimiento
    const vencida = servicio.dias_hasta_vencer < 0;
    const venceHoy = servicio.dias_hasta_vencer === 0;
    const color = vencida ? ROJO : AZUL;
    cajaRedondeada(ctx, MARGEN, 425, util, 310, 28, vencida ? '#fdf0f0' : '#edf5fb');
    ctx.textAlign = 'center';
    ctx.fillStyle = GRIS;
    ctx.font = `34px ${FUENTE}`;
    ctx.fillText('Monto a pagar', centro, 485);
    ctx.fillStyle = TEXTO;
    ajustarTexto(ctx, servicio.monto_texto, util - 80, 1, 118, 60);
    ctx.fillText(servicio.monto_texto, centro, 602);

    const fecha = convertirFechaATexto(servicio.fecha_vencimiento_periodo_actual);
    const aviso = (vencida ? 'Venció el ' : venceHoy ? 'Vence hoy, ' : 'Vence el ') + fecha;
    ctx.font = `bold 36px ${FUENTE}`;
    const anchoAviso = ctx.measureText(aviso).width + 72;
    cajaRedondeada(ctx, centro - anchoAviso / 2, 640, anchoAviso, 66, 33, color);
    ctx.fillStyle = '#ffffff';
    ctx.fillText(aviso, centro, 686);

    // Cuentas
    ctx.textAlign = 'left';
    ctx.fillStyle = TEXTO;
    ctx.font = `bold 34px ${FUENTE}`;
    ctx.fillText('Cuentas para su pago', MARGEN, 800);

    const inicio = 826;
    const alto = Math.min(108, 432 / cuentas.length);
    cuentas.forEach((cuenta, i) => {
        const arriba = inicio + i * alto;
        const medio = arriba + alto / 2;
        cajaRedondeada(ctx, MARGEN, arriba + 14, 10, alto - 28, 5, cuenta.color);

        ctx.textAlign = 'left';
        ctx.fillStyle = cuenta.color;
        ctx.font = `bold 34px ${FUENTE}`;
        ctx.fillText(cuenta.nombre, MARGEN + 34, medio + 12);
        let x = MARGEN + 34 + ctx.measureText(cuenta.nombre).width + 22;
        logosPorCuenta[i].forEach((img) => {
            dibujarContenida(ctx, img, x, medio - 30, 60, 60);
            x += 72;
        });

        ctx.textAlign = 'right';
        ctx.fillStyle = TEXTO;
        ctx.font = `bold 46px ${FUENTE}`;
        ctx.fillText(cuenta.numero, ANCHO - MARGEN, medio + 16);

        if (i < cuentas.length - 1) {
            ctx.fillStyle = '#e5e7eb';
            ctx.fillRect(MARGEN, arriba + alto - 1, util, 2);
        }
    });

    // Pie
    ctx.fillStyle = AZUL;
    ctx.fillRect(0, ALTO - 74, ANCHO, 74);
    ctx.textAlign = 'center';
    ctx.fillStyle = '#ffffff';
    ctx.font = `30px ${FUENTE}`;
    ctx.fillText('No se olvide confirmar su pago  ·  Imaginatics Peru SAC', centro, ALTO - 27);

    return canvas;
}

function canvasToBase64(canvas) {
    return canvas.toDataURL('image/jpeg', 0.88);
}
