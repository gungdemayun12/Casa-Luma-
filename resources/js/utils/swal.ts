import Swal from 'sweetalert2';

const buttonBase =
    'inline-flex items-center justify-center rounded-lg px-4 py-2 text-sm font-semibold transition-opacity hover:opacity-90 focus-visible:outline-2 focus-visible:outline-offset-2 disabled:cursor-not-allowed disabled:opacity-60';

const baseOptions = {
    buttonsStyling: false,
    reverseButtons: true,
    customClass: {
        popup: 'hadir-swal',
        title: 'hadir-swal-title',
        htmlContainer: 'hadir-swal-text',
        actions: 'hadir-swal-actions',
        confirmButton: `${buttonBase} bg-primary text-primary-foreground`,
        cancelButton: `${buttonBase} bg-secondary text-secondary-foreground`,
        denyButton: `${buttonBase} border border-border bg-card text-foreground`,
    },
};

export const toast = Swal.mixin({
    toast: true,
    position: 'top-end',
    showConfirmButton: false,
    timer: 3500,
    timerProgressBar: true,
    customClass: {
        popup: 'hadir-swal-toast',
        title: 'hadir-swal-toast-title',
        timerProgressBar: 'hadir-swal-toast-progress',
    },
    didOpen: (toast) => {
        toast.onmouseenter = Swal.stopTimer;
        toast.onmouseleave = Swal.resumeTimer;
    },
});

export const confirmAction = async (title: string, text: string, confirmButtonText = 'Ya, lanjutkan') => {
    return await Swal.fire({
        ...baseOptions,
        title,
        text,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText,
        cancelButtonText: 'Batal',
    });
};

export const notifySuccess = (title: string, text?: string) => {
    return Swal.fire({
        ...baseOptions,
        title,
        text,
        icon: 'success',
        confirmButtonText: 'OK',
    });
};

export const notifyError = (title: string, text?: string) => {
    return Swal.fire({
        ...baseOptions,
        title,
        text,
        icon: 'error',
        confirmButtonText: 'Tutup',
    });
};
