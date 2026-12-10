(() => {
    const remplacerImage = (image) => {
        if (image instanceof HTMLImageElement && image.classList.contains('image-identite-source')) {
            image.parentElement.querySelector('.identite-initiales')?.removeAttribute('aria-hidden');
            image.remove();
        }
    };
    document.addEventListener('error', (event) => remplacerImage(event.target), true);
    document.addEventListener('DOMContentLoaded', () => {
        document.querySelectorAll('.image-identite-source').forEach(image => {
            if (image.complete && !image.naturalWidth) remplacerImage(image);
        });
    });
    document.addEventListener('click', event => {
        const bouton = event.target.closest('[data-charger-youtube]');
        if (!bouton) return;
        const cadre = bouton.closest('.video-cadre');
        const id = bouton.dataset.chargerYoutube;
        if (!cadre || !/^[a-zA-Z0-9_-]{11}$/.test(id)) return;
        const iframe = document.createElement('iframe');
        iframe.src = `https://www.youtube-nocookie.com/embed/${id}?rel=0`;
        iframe.title = bouton.dataset.titreVideo || 'Vidéo de présentation';
        iframe.allow = 'encrypted-media; picture-in-picture; fullscreen';
        iframe.allowFullscreen = true;
        iframe.referrerPolicy = 'strict-origin-when-cross-origin';
        cadre.replaceChildren(iframe);
        cadre.classList.add('video-cadre--chargee');
        iframe.focus();
    });
})();
