import './bootstrap';
import { Passkeys } from '@laravel/passkeys';

// --- Face ID / huella (passkeys) -------------------------------------------------
window.Passkeys = Passkeys;

/** Mensaje en español para los errores de passkeys */
window.mensajePasskey = (e) => {
    switch (e?.name) {
        case 'UserCancelledError': return 'Se canceló. Inténtalo de nuevo cuando quieras.';
        case 'PasskeyExistsError': return 'Este dispositivo ya está activado.';
        case 'NotSupportedError': return 'Este navegador no permite Face ID ni huella.';
        case 'InvalidDomainError': return 'Face ID solo funciona entrando por el dominio con https.';
        case 'UnexpectedResponseError':
            if (e.redirected && /\/(login|confirmar-clave)/.test(e.url)) return 'La sesión venció. Recarga la página e inicia sesión de nuevo.';
            return 'Respuesta inesperada del servidor. Recarga la página e inténtalo de nuevo.';
        case 'ServerError':
            if (e.status === 423) return 'Por seguridad, confirma tu contraseña de nuevo (recarga la página).';
            if (e.status === 429) return 'Demasiados intentos. Espera un minuto.';
            return e.message || 'El servidor no aceptó la llave.';
        default: return e?.message || 'No se pudo completar. Inténtalo de nuevo.';
    }
};

// --- PWA ---------------------------------------------------------------------
if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js').catch(() => {});
    });
}

// Borra las páginas guardadas para consultar sin conexión (al cerrar sesión o al llegar al login)
function limpiarPaginasGuardadas() {
    if ('caches' in window) {
        caches.delete('paginas');
    }
    navigator.serviceWorker?.controller?.postMessage('limpiar');
}

if (location.pathname.startsWith('/login')) {
    limpiarPaginasGuardadas();
}

document.addEventListener('submit', (e) => {
    const form = e.target;

    // Sin conexión no se envía nada: la copia guardada es solo para consultar
    if (!navigator.onLine || window.copiaGuardada) {
        e.preventDefault();
        e.stopImmediatePropagation();
        window.dispatchEvent(new CustomEvent('envio-sin-conexion'));
        return;
    }

    if (form.action && new URL(form.action, location.href).pathname === '/logout') {
        limpiarPaginasGuardadas();
        sessionStorage.setItem('cerro-sesion', '1'); // el login no pide Face ID solo después de salir
    } else if (form.action && new URL(form.action, location.href).pathname === '/login') {
        sessionStorage.removeItem('cerro-sesion');
    }
}, true);
