import './bootstrap';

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
    }
}, true);
