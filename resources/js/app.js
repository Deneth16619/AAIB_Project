// Opens and closes the sidebar on small screens.
const menuButton = document.querySelector('[data-menu-button]');

menuButton?.addEventListener('click', () => {
    const open = document.getElementById('sidebar').classList.toggle('is-open');
    menuButton.setAttribute('aria-expanded', String(open));
});
