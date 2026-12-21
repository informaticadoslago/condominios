//import './bootstrap';

import Swal from "sweetalert2";

// Exponer SweetAlert2 globalmente para Alpine
window.Swal = Swal;

// Gráficas: Chart.js global, para usarlo desde Alpine en las vistas
import Chart from "chart.js/auto";

window.Chart = Chart;
import './mysweetalert2';
import './tab-style';
import './notificaciones-push';
import './visor-pdf';
import './editor-comentarios';

// El menú lateral de "Comunidades accesibles" no es reactivo (es PHP suelto en
// el layout, no un componente Livewire): recargamos la página al crear,
// modificar, dar de baja o reactivar una comunidad para que se recalcule.
window.addEventListener('comunidad-guardada', () => window.location.reload());

// Mismo caso que "Comunidades accesibles": el selector de "Empresas contables"
// del sidebar tampoco es reactivo.
window.addEventListener('empresa-contable-guardada', () => window.location.reload());