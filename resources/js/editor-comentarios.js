// Editor de los comentarios de las notas de una prueba (ver Pruebas\Notas): el HTML que
// escribe es el que se guarda y el que va a Moodle. Los textos de su barra, en castellano;
// tienen que estar antes de que se abra el primer editor, que es cuando se dibuja la barra.

import Trix from 'trix';

Object.assign(Trix.config.lang, {
    attachFiles: 'Adjuntar ficheros',
    bold: 'Negrita',
    bullets: 'Lista',
    captionPlaceholder: 'Pie…',
    code: 'Código',
    heading1: 'Título',
    indent: 'Más sangría',
    italic: 'Cursiva',
    link: 'Enlace',
    numbers: 'Lista numerada',
    outdent: 'Menos sangría',
    quote: 'Cita',
    redo: 'Rehacer',
    remove: 'Quitar',
    strike: 'Tachado',
    undo: 'Deshacer',
    unlink: 'Quitar enlace',
    url: 'Dirección',
    urlPlaceholder: 'Escribe una dirección…',
});

// Sin adjuntos: solo texto con formato.
document.addEventListener('trix-file-accept', (evento) => evento.preventDefault());
