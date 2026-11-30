import Swal from 'sweetalert2';
import 'sweetalert2/dist/sweetalert2.min.css';

const toast = Swal.mixin({
    toast: true,
    position: 'top-end',
    showConfirmButton: false,
    showCloseButton: true,
    timer: 5000,
    timerProgressBar: true,
    customClass: {
        popup: 'app-toast',
        title: 'app-toast-title',
    },
    didOpen: (element) => {
        element.addEventListener('mouseenter', Swal.stopTimer);
        element.addEventListener('mouseleave', Swal.resumeTimer);
    },
});

export function notifySuccess(message) {
    toast.fire({ icon: 'success', iconColor: '#79a52b', title: message });
}

export function notifyError(message) {
    toast.fire({ icon: 'error', titleText: message, timer: null, timerProgressBar: false, closeButtonAriaLabel: 'Cerrar notificación' });
}
