import { useEffect, useState } from 'react';

/**
 * Whether the dark theme is currently on.
 *
 * The theme is a `dark` class on <html>, written before first paint by the
 * inline script in `app.blade.php` and toggled at runtime by ThemeToggle.
 * Nothing about that is reactive, so anything that has to *look* different in
 * dark mode — rather than merely be recoloured by CSS — has to watch the
 * attribute itself. A logo is the obvious case: a wordmark drawn in dark ink
 * disappears against a dark header, and no amount of CSS fixes an image.
 *
 * Starts false so the server-rendered markup and the first client render
 * agree; the effect corrects it immediately on mount.
 */
export default function useDarkTheme() {
    const [dark, setDark] = useState(false);

    useEffect(() => {
        const root = document.documentElement;
        const read = () => setDark(root.classList.contains('dark'));

        read();

        const observer = new MutationObserver(read);
        observer.observe(root, { attributes: true, attributeFilter: ['class'] });

        return () => observer.disconnect();
    }, []);

    return dark;
}
