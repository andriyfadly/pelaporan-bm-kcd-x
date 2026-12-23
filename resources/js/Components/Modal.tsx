import { useEffect, useId, useRef, type ReactNode } from 'react';
import { X } from 'lucide-react';

interface ModalProps {
    isOpen: boolean;
    onClose: () => void;
    title: string;
    children: ReactNode;
    maxWidth?: 'sm' | 'md' | 'lg' | 'xl' | '2xl' | '3xl' | '4xl';
    fullScreen?: boolean;
    closeDisabled?: boolean;
}

const MAX_WIDTH_CLASSES: Record<string, string> = {
    sm: 'max-w-sm',
    md: 'max-w-md',
    lg: 'max-w-lg',
    xl: 'max-w-xl',
    '2xl': 'max-w-2xl',
    '3xl': 'max-w-3xl',
    '4xl': 'max-w-4xl',
};

export default function Modal({ isOpen, onClose, title, children, maxWidth = 'lg', fullScreen = false, closeDisabled = false }: ModalProps) {
    const dialogRef = useRef<HTMLDivElement>(null);
    const bodyRef = useRef<HTMLDivElement>(null);
    const sebelumnyaFokus = useRef<HTMLElement | null>(null);
    const onCloseRef = useRef(onClose);
    const closeDisabledRef = useRef(closeDisabled);
    closeDisabledRef.current = closeDisabled;
    onCloseRef.current = onClose;
    // Satu halaman bisa merender beberapa modal sekaligus; id judul harus unik
    // agar `aria-labelledby` tidak menunjuk judul modal yang salah.
    const judulId = useId();

    useEffect(() => {
        if (!isOpen) {
            return;
        }

        const handleKeyDown = (e: KeyboardEvent) => {
            if (e.key === 'Escape') {
                if (!closeDisabledRef.current) onCloseRef.current();

                return;
            }

            // Jebak fokus di dalam dialog: tanpa ini Tab bisa masuk ke konten
            // di belakang backdrop yang tidak terlihat.
            if (e.key !== 'Tab' || !dialogRef.current) {
                return;
            }

            const fokusable = Array.from(dialogRef.current.querySelectorAll<HTMLElement>(
                'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])',
            )).filter((element) => element.getClientRects().length > 0);

            if (fokusable.length === 0) {
                e.preventDefault();
                dialogRef.current.focus();
                return;
            }

            const pertama = fokusable[0];
            const terakhir = fokusable[fokusable.length - 1];

            if (e.shiftKey && document.activeElement === pertama) {
                e.preventDefault();
                terakhir.focus();
            } else if (!e.shiftKey && document.activeElement === terakhir) {
                e.preventDefault();
                pertama.focus();
            }
        };

        sebelumnyaFokus.current = document.activeElement as HTMLElement | null;
        document.addEventListener('keydown', handleKeyDown);
        document.body.style.overflow = 'hidden';

        // Fokus ke field pertama di body modal (bukan tombol X di header).
        const fokusableAwal =
            bodyRef.current?.querySelector<HTMLElement>(
                'input:not([type="hidden"]):not([readonly]):not([disabled]), select:not([disabled]), textarea:not([readonly]):not([disabled])',
            ) ??
            bodyRef.current?.querySelector<HTMLElement>('button:not([disabled]), a[href]') ??
            dialogRef.current?.querySelector<HTMLElement>('button:not([disabled])');
        fokusableAwal?.focus();

        return () => {
            document.removeEventListener('keydown', handleKeyDown);
            document.body.style.overflow = '';
            sebelumnyaFokus.current?.focus();
        };
    }, [isOpen]);

    if (!isOpen) {
        return null;
    }

    return (
        <div
            className={`fixed inset-0 z-50 flex items-center justify-center bg-black/50 animate-in fade-in duration-150 ${fullScreen ? '' : 'p-4'}`}
            onClick={(e) => {
                if (!closeDisabled && e.target === e.currentTarget) {
                    onClose();
                }
            }}
        >
            <div
                ref={dialogRef}
                tabIndex={-1}
                role="dialog"
                aria-modal="true"
                aria-labelledby={judulId}
                className={`bg-white shadow-xl w-full flex flex-col overflow-hidden ${fullScreen ? 'h-dvh' : `rounded-2xl ${MAX_WIDTH_CLASSES[maxWidth] || 'max-w-lg'} max-h-[90vh]`}`}
            >
                <div className={`flex shrink-0 items-center justify-between border-b border-slate-100 ${fullScreen ? 'px-4 py-3 sm:px-6' : 'px-6 py-4'}`}>
                    <h3 id={judulId} className="font-bold text-slate-800">
                        {title}
                    </h3>
                    <button
                        type="button"
                        onClick={() => { if (!closeDisabled) onClose(); }}
                        aria-label="Tutup dialog"
                        disabled={closeDisabled}
                        className="inline-flex min-h-11 min-w-11 shrink-0 items-center justify-center rounded-lg text-slate-600 transition hover:bg-slate-100 hover:text-slate-800 disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        <X className="w-5 h-5" />
                    </button>
                </div>
                <div ref={bodyRef} className={fullScreen ? 'min-h-0 flex-1 p-4 sm:p-6' : 'p-6 overflow-y-auto'}>{children}</div>
            </div>
        </div>
    );
}
