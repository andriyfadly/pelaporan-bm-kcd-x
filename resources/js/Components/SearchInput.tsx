import { useEffect, useRef, useState } from 'react';
import { Search, X } from 'lucide-react';

interface SearchInputProps {
    id?: string;
    value: string;
    onChange: (val: string) => void;
    placeholder?: string;
    className?: string;
    ariaLabel?: string;
    debounceMs?: number;
}

export default function SearchInput({
    id,
    value,
    onChange,
    placeholder = 'Cari data...',
    className = '',
    ariaLabel,
    debounceMs = 0,
}: SearchInputProps) {
    const [localValue, setLocalValue] = useState(value);
    const timerRef = useRef<ReturnType<typeof setTimeout> | null>(null);
    const onChangeRef = useRef(onChange);
    const lastEmittedRef = useRef(value);

    onChangeRef.current = onChange;

    // Sinkronkan hanya saat prop `value` diubah dari luar (mis. tombol Reset Filter),
    // bukan saat response pencarian lama selesai lebih lambat dari ketikan user.
    useEffect(() => {
        if (debounceMs <= 0) {
            setLocalValue(value);
            lastEmittedRef.current = value;
            return;
        }

        if (value !== lastEmittedRef.current) {
            setLocalValue(value);
            lastEmittedRef.current = value;
        }
    }, [value, debounceMs]);

    useEffect(() => () => {
        if (timerRef.current) {
            clearTimeout(timerRef.current);
        }
    }, []);

    const handleChange = (next: string) => {
        setLocalValue(next);

        if (debounceMs <= 0) {
            lastEmittedRef.current = next;
            onChangeRef.current(next);
            return;
        }

        if (timerRef.current) {
            clearTimeout(timerRef.current);
        }

        timerRef.current = setTimeout(() => {
            lastEmittedRef.current = next;
            onChangeRef.current(next);
        }, debounceMs);
    };

    const handleClear = () => {
        if (timerRef.current) {
            clearTimeout(timerRef.current);
        }
        setLocalValue('');
        lastEmittedRef.current = '';
        onChangeRef.current('');
    };

    const displayedValue = debounceMs > 0 ? localValue : value;

    return (
        <div className={`relative ${className}`}>
            <Search className="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
            <input
                id={id}
                type="text"
                value={displayedValue}
                onChange={(e) => handleChange(e.target.value)}
                placeholder={placeholder}
                aria-label={ariaLabel ?? placeholder}
                className="w-full pl-9 pr-8 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:bg-white transition"
            />
            {displayedValue && (
                <button
                    type="button"
                    onClick={handleClear}
                    aria-label="Bersihkan pencarian"
                    className="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 p-0.5"
                >
                    <X className="w-3.5 h-3.5" />
                </button>
            )}
        </div>
    );
}
