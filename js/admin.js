document.addEventListener('DOMContentLoaded', function () {
    const toggleBtn = document.getElementById('admin-nav-toggle');
    const drawer = document.getElementById('admin-nav-drawer');
    if (toggleBtn && drawer) {
        toggleBtn.addEventListener('click', function () {
            const isOpen = drawer.classList.toggle('is-open');
            toggleBtn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        });
    }
});
