import Modal from '@/Components/Modal';
import { AlertTriangle } from 'lucide-react';
import type { ReactNode } from 'react';

interface ConfirmDialogProps {
    isOpen: boolean;
    onClose: () => void;
    onConfirm: () => void;
    title: string;
    message: string;
    confirmText?: string;
    isDestructive?: boolean;
    processing?: boolean;
    processingText?: string;
    details?: ReactNode;
    closeOnConfirm?: boolean;
}

export default function ConfirmDialog({
    isOpen,
    onClose,
    onConfirm,
    title,
    message,
    confirmText = 'Konfirmasi',
    isDestructive = true,
    processing = false,
    processingText = 'Memproses…',
    details,
    closeOnConfirm = true,
}: ConfirmDialogProps) {
    return (
        <Modal isOpen={isOpen} onClose={() => { if (!processing) onClose(); }} title={title} maxWidth={details ? '2xl' : 'sm'} closeDisabled={processing}>
            <div className="flex items-start gap-4">
                <div className={`p-3 rounded-xl shrink-0 ${details ? 'hidden sm:block' : ''} ${isDestructive ? 'bg-rose-50 text-rose-600' : 'bg-blue-50 text-blue-600'}`}>
                    <AlertTriangle className="w-6 h-6" />
                </div>
                <div className="min-w-0 flex-1" aria-busy={processing}>
                    <p className="text-sm text-slate-600 leading-relaxed">{message}</p>
                    {!processing && details}
                    {processing && <div role="status" className="mt-4 space-y-2 rounded-xl border border-blue-200 bg-blue-50 p-3 text-sm font-semibold text-blue-800">
                        <p>{processingText}</p>
                        <progress aria-label={processingText} className="h-2 w-full accent-blue-600" />
                        <p className="text-xs font-normal">Tunggu respons server. Jangan tutup atau muat ulang halaman.</p>
                    </div>}
                    <div className="mt-6 flex flex-wrap justify-end gap-2">
                        <button
                            type="button"
                            onClick={onClose}
                            disabled={processing}
                            className="px-4 py-2 text-xs font-bold text-slate-600 hover:bg-slate-100 rounded-xl transition"
                        >
                            Batal
                        </button>
                        <button
                            type="button"
                            disabled={processing}
                            onClick={() => {
                                onConfirm();
                                if (closeOnConfirm) onClose();
                            }}
                            className={`px-4 py-2 text-xs font-bold text-white rounded-xl shadow-sm transition ${
                                isDestructive ? 'bg-rose-600 hover:bg-rose-700' : 'bg-blue-600 hover:bg-blue-700'
                            }`}
                        >
                            {processing ? 'Memproses…' : confirmText}
                        </button>
                    </div>
                </div>
            </div>
        </Modal>
    );
}
