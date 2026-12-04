// O Alinhavo usa só o tema claro da marca (grafite, dourado e fundo creme).
// As telas, campos e etiquetas foram desenhados para ele; o modo escuro do
// sistema operacional não é aplicado.

export type Appearance = 'light';

export function initializeTheme() {
    document.documentElement.classList.remove('dark');
    document.documentElement.style.colorScheme = 'light';
    try {
        localStorage.removeItem('appearance');
    } catch {
        /* sem armazenamento: nada a limpar */
    }
}
