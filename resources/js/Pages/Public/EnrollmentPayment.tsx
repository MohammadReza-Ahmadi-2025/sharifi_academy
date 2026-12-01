import { SiteDefaultHead } from '@/Components/Site/SiteDefaultHead';
import AppLayout from '@/Layouts/AppLayout';
import { formatPersianDateTime } from '@/lib/format-persian-datetime';
import { toWesternDigits } from '@/lib/utils';
import { router, useForm } from '@inertiajs/react';
import { Clock3, Copy, CreditCard, Upload } from 'lucide-react';
import { FormEvent, useEffect, useMemo, useState } from 'react';

type Props = {
    enrollment: {
        id: number;
        price_amount: number;
        reserved_until: string | null;
        seconds_remaining: number;
        course: {
            id: number | null;
            title: string | null;
            slug: string | null;
            url: string | null;
        };
        class: {
            id: number | null;
            name: string | null;
            code: string | null;
        };
    };
    payment: {
        card_number: string | null;
        card_holder: string | null;
        bank_name: string | null;
    };
    window_minutes: number;
    submit_url: string;
};

function toPersianDigits(value: string) {
    return value.replace(/\d/g, (digit) => '۰۱۲۳۴۵۶۷۸۹'[Number(digit)] ?? digit);
}

function formatAmount(amount: number) {
    return `${amount.toLocaleString('fa-IR')} ریال`;
}

function formatCountdown(totalSeconds: number) {
    const safe = Math.max(0, totalSeconds);
    const minutes = Math.floor(safe / 60);
    const seconds = safe % 60;
    const raw = `${String(minutes).padStart(2, '0')}:${String(seconds).padStart(2, '0')}`;

    return toPersianDigits(raw);
}

export default function EnrollmentPayment({ enrollment, payment, window_minutes, submit_url }: Props) {
    const [secondsLeft, setSecondsLeft] = useState(enrollment.seconds_remaining);
    const [copied, setCopied] = useState(false);
    const form = useForm<{ receipt: File | null }>({
        receipt: null,
    });

    useEffect(() => {
        setSecondsLeft(enrollment.seconds_remaining);
    }, [enrollment.seconds_remaining]);

    useEffect(() => {
        if (secondsLeft <= 0) {
            return;
        }

        const timer = window.setInterval(() => {
            setSecondsLeft((current) => Math.max(0, current - 1));
        }, 1000);

        return () => window.clearInterval(timer);
    }, [secondsLeft <= 0]);

    useEffect(() => {
        if (secondsLeft !== 0) {
            return;
        }

        router.reload({ only: ['enrollment', 'payment'] });
    }, [secondsLeft]);

    const cardDigits = useMemo(() => {
        if (!payment.card_number) {
            return '';
        }

        return toWesternDigits(payment.card_number).replace(/\D/g, '');
    }, [payment.card_number]);

    const cardDisplay = useMemo(() => {
        if (cardDigits === '') {
            return null;
        }

        const grouped = cardDigits.replace(/(\d{4})(?=\d)/g, '$1-');

        return toPersianDigits(grouped);
    }, [cardDigits]);

    const copyCard = async () => {
        if (cardDigits === '') {
            return;
        }

        try {
            await navigator.clipboard.writeText(cardDigits);
            setCopied(true);
            window.setTimeout(() => setCopied(false), 2000);
        } catch {
            setCopied(false);
        }
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(submit_url, {
            forceFormData: true,
        });
    };

    const expired = secondsLeft <= 0;

    return (
        <AppLayout>
            <SiteDefaultHead
                title="پرداخت کارت‌به‌کارت"
                description={`پرداخت شهریه ${enrollment.course.title ?? 'دوره'} به‌صورت کارت‌به‌کارت`}
            />

            <div className="mx-auto max-w-2xl px-4 py-8 sm:px-6 lg:py-12">
                <div className="overflow-hidden rounded-3xl border border-secondary/70 bg-neutral-white shadow-lg">
                    <div className="border-b border-secondary/60 bg-primary px-5 py-5 text-on-primary sm:px-7">
                        <p className="text-sm opacity-90">ثبت‌نام دوره</p>
                        <h1 className="mt-1 text-xl font-extrabold sm:text-2xl">
                            {enrollment.course.title ?? 'پرداخت شهریه'}
                        </h1>
                        {enrollment.class.name ? (
                            <p className="mt-2 text-sm opacity-90">
                                کلاس {enrollment.class.name}
                                {enrollment.class.code ? ` · ${enrollment.class.code}` : ''}
                            </p>
                        ) : null}
                    </div>

                    <div className="space-y-6 px-5 py-6 sm:px-7 sm:py-8">
                        <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-primary/8 px-4 py-3">
                            <div>
                                <p className="text-xs font-semibold text-neutral-black/55">مبلغ قابل پرداخت</p>
                                <p className="mt-1 text-lg font-extrabold text-primary">
                                    {formatAmount(enrollment.price_amount)}
                                </p>
                            </div>
                            <div className="text-end">
                                <p className="inline-flex items-center gap-1.5 text-xs font-semibold text-neutral-black/55">
                                    <Clock3 className="size-3.5" />
                                    مهلت باقی‌مانده
                                </p>
                                <p
                                    className={`mt-1 font-mono text-xl font-extrabold tracking-wide ${
                                        expired ? 'text-rose-600' : 'text-neutral-black'
                                    }`}
                                    dir="ltr"
                                >
                                    {formatCountdown(secondsLeft)}
                                </p>
                                {enrollment.reserved_until ? (
                                    <p className="mt-1 text-[11px] text-neutral-black/45">
                                        تا {formatPersianDateTime(enrollment.reserved_until, 'timeShort')}
                                    </p>
                                ) : null}
                            </div>
                        </div>

                        {expired ? (
                            <div className="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
                                مهلت {window_minutes.toLocaleString('fa-IR')} دقیقه‌ای پرداخت تمام شد. به صفحه
                                دوره برگردید و دوباره ثبت‌نام کنید.
                                {enrollment.course.url ? (
                                    <a
                                        href={enrollment.course.url}
                                        className="mt-2 block font-bold text-rose-900 underline"
                                    >
                                        بازگشت به دوره
                                    </a>
                                ) : null}
                            </div>
                        ) : (
                            <>
                                <section className="space-y-3">
                                    <h2 className="flex items-center gap-2 text-base font-extrabold text-neutral-black">
                                        <CreditCard className="size-4 text-primary" />
                                        کارت‌به‌کارت
                                    </h2>
                                    <p className="text-sm leading-relaxed text-neutral-black/70">
                                        مبلغ را به کارت زیر واریز کنید، سپس عکس فیش را تا پایان مهلت آپلود
                                        کنید.
                                    </p>

                                    {cardDisplay ? (
                                        <div
                                            className="relative mx-auto w-full max-w-md overflow-hidden rounded-[1.1rem] p-5 text-white shadow-[0.4rem_0.85rem_1.4rem_rgba(0,0,0,0.28)] sm:p-6"
                                            style={{
                                                background:
                                                    'linear-gradient(145deg, rgb(var(--color-primary-rgb) / 0.92) 0%, rgb(var(--color-primary-rgb) / 0.55) 42%, rgba(15, 23, 42, 0.88) 100%)',
                                            }}
                                        >
                                            <div
                                                className="pointer-events-none absolute inset-0 opacity-40"
                                                style={{
                                                    background:
                                                        'radial-gradient(circle at 18% 20%, rgba(255,255,255,0.35), transparent 42%), radial-gradient(circle at 88% 78%, rgba(255,255,255,0.12), transparent 36%)',
                                                }}
                                            />
                                            <div className="pointer-events-none absolute inset-0 backdrop-blur-[1px]" />

                                            <div className="relative space-y-5">
                                                <div className="flex items-start justify-between gap-3">
                                                    <div>
                                                        <p className="text-[11px] font-semibold tracking-wide text-white/70">
                                                            کارت مقصد
                                                        </p>
                                                        {payment.bank_name ? (
                                                            <p className="mt-1 text-sm font-bold text-white/95">
                                                                بانک {payment.bank_name}
                                                            </p>
                                                        ) : (
                                                            <p className="mt-1 text-sm font-bold text-white/95">
                                                                کارت‌به‌کارت
                                                            </p>
                                                        )}
                                                    </div>
                                                    <CreditCard className="size-9 text-white/35" strokeWidth={1.25} />
                                                </div>

                                                <div className="flex items-center gap-3">
                                                    <div
                                                        className="h-9 w-12 shrink-0 rounded-md border border-white/25 shadow-inner"
                                                        style={{
                                                            background:
                                                                'linear-gradient(135deg, #f5e6a8 0%, #d4af37 45%, #b8922a 100%)',
                                                        }}
                                                        aria-hidden
                                                    />
                                                    <div className="h-5 w-5 rounded-full border border-white/35 opacity-70" aria-hidden />
                                                </div>

                                                <div className="flex items-center gap-2 sm:gap-3">
                                                    <p
                                                        className="min-w-0 flex-1 font-mono text-lg font-extrabold tracking-[0.18em] text-white drop-shadow-sm sm:text-xl"
                                                        dir="ltr"
                                                    >
                                                        {cardDisplay}
                                                    </p>
                                                    <button
                                                        type="button"
                                                        onClick={copyCard}
                                                        className="inline-flex shrink-0 items-center gap-1.5 rounded-lg border border-white/35 bg-white/15 px-2.5 py-2 text-xs font-bold text-white backdrop-blur-sm transition hover:bg-white/25"
                                                    >
                                                        <Copy className="size-3.5" />
                                                        {copied ? 'کپی شد' : 'کپی'}
                                                    </button>
                                                </div>

                                                {payment.card_holder ? (
                                                    <div>
                                                        <p className="text-[11px] font-medium text-white/60">
                                                            صاحب کارت
                                                        </p>
                                                        <p className="mt-0.5 text-sm font-semibold tracking-wide text-white/95">
                                                            {payment.card_holder}
                                                        </p>
                                                    </div>
                                                ) : null}
                                            </div>
                                        </div>
                                    ) : (
                                        <div className="rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                                            شماره کارت هنوز در تنظیمات سایت ثبت نشده است. با پشتیبانی تماس
                                            بگیرید.
                                        </div>
                                    )}
                                </section>

                                <form onSubmit={submit} className="space-y-4">
                                    <label className="block space-y-2">
                                        <span className="flex items-center gap-2 text-sm font-bold text-neutral-black">
                                            <Upload className="size-4 text-primary" />
                                            آپلود فیش پرداخت
                                        </span>
                                        <input
                                            type="file"
                                            accept="image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp"
                                            disabled={form.processing}
                                            onChange={(event) => {
                                                const file = event.target.files?.[0] ?? null;
                                                form.setData('receipt', file);
                                            }}
                                            className="block w-full rounded-xl border border-secondary bg-neutral-white px-3 py-2.5 text-sm file:me-3 file:rounded-lg file:border-0 file:bg-primary/10 file:px-3 file:py-1.5 file:text-xs file:font-bold file:text-primary"
                                        />
                                        {form.data.receipt ? (
                                            <p className="text-xs text-neutral-black/55">
                                                فایل انتخاب‌شده: {form.data.receipt.name}
                                            </p>
                                        ) : null}
                                        {form.errors.receipt ? (
                                            <p className="text-xs text-rose-600">{form.errors.receipt}</p>
                                        ) : (
                                            <p className="text-xs text-neutral-black/45">
                                                فقط JPG، PNG یا WebP — حداکثر ۵ مگابایت
                                            </p>
                                        )}
                                    </label>

                                    <button
                                        type="submit"
                                        disabled={form.processing || !form.data.receipt || !payment.card_number}
                                        className="flex w-full items-center justify-center rounded-xl bg-primary px-4 py-3 text-sm font-extrabold text-on-primary transition hover:opacity-95 disabled:opacity-50"
                                    >
                                        {form.processing ? 'در حال ارسال…' : 'ثبت فیش و ارسال برای بررسی'}
                                    </button>
                                </form>
                            </>
                        )}
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
