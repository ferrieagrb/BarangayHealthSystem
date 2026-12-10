document.addEventListener('DOMContentLoaded', function () {
    initializeFamilyRegistration();

    // Flash success messages as a brief popup toast instead of a page banner.
    const toast = document.getElementById('familyPageAlert');
    if (toast) {
        window.setTimeout(function () {
            if (!toast.isConnected) return;
            toast.classList.add('is-hiding');
            window.setTimeout(function () {
                if (toast.isConnected) toast.remove();
            }, 220);
        }, 4500);
    }
});
