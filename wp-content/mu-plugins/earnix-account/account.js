document.addEventListener('click', (event) => {
    document.querySelectorAll('.earnix-account-menu[open]').forEach((menu) => {
        if (!menu.contains(event.target)) {
            menu.open = false;
        }
    });
});

document.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape') {
        return;
    }

    const menu = event.target.closest('.earnix-account-menu[open]');
    if (menu) {
        menu.open = false;
        menu.querySelector('summary').focus();
    }
});

const displayNameField = document.getElementById('earnix-display-name');
const previewName = document.querySelector('[data-earnix-preview-name]');
const previewAvatar = document.querySelector('[data-earnix-preview-avatar]');
const previewInitial = previewAvatar?.querySelector('.earnix-account-avatar-initial');

if (displayNameField && previewName && previewInitial) {
    const segmenter = typeof Intl.Segmenter === 'function'
        ? new Intl.Segmenter(undefined, { granularity: 'grapheme' })
        : null;
    const savedName = previewName.textContent;

    displayNameField.addEventListener('input', () => {
        const name = displayNameField.value.trim() || savedName;
        const initial = segmenter
            ? segmenter.segment(name).containing(0)?.segment
            : Array.from(name)[0];

        previewName.textContent = name;
        previewInitial.textContent = initial || '؟';
    });
}

const photoField = document.getElementById('earnix-profile-photo');
const previewImage = previewAvatar?.querySelector('img');

if (photoField && previewImage && previewInitial) {
    const savedPhoto = previewImage.getAttribute('src') || '';
    let previewUrl = '';

    photoField.addEventListener('change', () => {
        if (previewUrl) {
            URL.revokeObjectURL(previewUrl);
        }
        const photo = photoField.files[0];
        const allowedTypes = ['image/jpeg', 'image/png', 'image/webp'];
        previewUrl = photo && allowedTypes.includes(photo.type) && photo.size <= 5 * 1024 * 1024
            ? URL.createObjectURL(photo)
            : '';
        const source = previewUrl || savedPhoto;

        if (source) {
            previewImage.src = source;
        } else {
            previewImage.removeAttribute('src');
        }
        previewImage.hidden = !source;
        previewInitial.hidden = Boolean(source);
    });
}
