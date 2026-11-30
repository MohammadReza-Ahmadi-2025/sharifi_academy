import { AdminButton } from '@/Components/Admin/shared/ui/button';
import { Badge } from '@/Components/Admin/shared/ui/badge';
import { Card } from '@/Components/Admin/shared/ui/card';
import { FormField } from '@/Components/Admin/shared/ui/form-field';
import { formatNumberInput } from '@/Components/Admin/shared/lib/format-number';
import { findSelectOption, mapToSelectOptions } from '@/Components/Admin/shared/lib/select-options';
import { MoneyInput } from '@/Components/Admin/shared/ui/money-input';
import { Select } from '@/Components/Admin/shared/ui/select';
import {
    Table,
    TableBody,
    TableCell,
    TableEmptyState,
    TableHead,
    TableHeader,
    TableRow,
} from '@/Components/Admin/shared/ui/table';
import { Textarea } from '@/Components/Admin/shared/ui/textarea';
import { router, useForm } from '@inertiajs/react';
import { RefreshCw, UserPlus } from 'lucide-react';
import { useConfirmToast } from '@/Components/shared/hooks/use-confirm-toast';
import { FormEvent, useState } from 'react';

type EnrollmentRow = {
    id: number;
    user_label: string;
    user_mobile?: string | null;
    adobe_linked?: boolean;
    status: string;
    status_label: string;
    price_amount: number;
    has_receipt?: boolean;
    receipt_url?: string | null;
};

type Props = {
    routePrefix?: string;
    courseId: number;
    classId: number;
    enrollments: EnrollmentRow[];
    showAdobeConnect: boolean;
    userOptions: { value: number; label: string }[];
    enrollmentStatusOptions: { value: string; label: string }[];
    defaultPrice: number;
    canCreate: boolean;
    canUpdate: boolean;
    canDelete: boolean;
};

export function ClassEnrollmentPanel({
    routePrefix = '/admin',
    courseId,
    classId,
    enrollments,
    showAdobeConnect,
    userOptions,
    enrollmentStatusOptions,
    defaultPrice,
    canCreate,
    canUpdate,
    canDelete,
}: Props) {
    const confirmToast = useConfirmToast();
    const [syncingId, setSyncingId] = useState<number | null>(null);
    const [bulkSyncing, setBulkSyncing] = useState(false);

    if (!canCreate && enrollments.length === 0) {
        return null;
    }

    const baseUrl = `${routePrefix}/courses/${courseId}/classes/${classId}/enrollments`;
    const userSelectOptions = mapToSelectOptions(userOptions);
    const statusSelectOptions = mapToSelectOptions(enrollmentStatusOptions);
    const pendingAdobeCount = showAdobeConnect
        ? enrollments.filter((row) => row.status === 'confirmed' && !row.adobe_linked).length
        : 0;

    const form = useForm({
        user_id: userOptions[0]?.value ?? 0,
        status: 'confirmed',
        price_amount: defaultPrice,
        admin_note: '',
    });

    const submitEnrollment = (event: FormEvent) => {
        event.preventDefault();
        form.post(baseUrl, { preserveScroll: true });
    };

    const updateStatus = (row: EnrollmentRow, status: 'confirmed' | 'cancelled') => {
        router.put(
            `${baseUrl}/${row.id}`,
            {
                status,
                price_amount: row.price_amount,
            },
            { preserveScroll: true },
        );
    };

    const rejectEnrollment = (row: EnrollmentRow) => {
        confirmToast(`ثبت‌نام «${row.user_label}» رد شود؟`, () => {
            updateStatus(row, 'cancelled');
        });
    };

    const syncAdobe = (row: EnrollmentRow) => {
        setSyncingId(row.id);
        router.post(`${baseUrl}/${row.id}/sync-adobe`, {}, {
            preserveScroll: true,
            onFinish: () => setSyncingId(null),
        });
    };

    const syncAdobeBulk = () => {
        setBulkSyncing(true);
        router.post(`${baseUrl}/sync-adobe`, { only_missing: true }, {
            preserveScroll: true,
            onFinish: () => setBulkSyncing(false),
        });
    };

    const removeEnrollment = (row: EnrollmentRow) => {
        confirmToast(`ثبت‌نام «${row.user_label}» حذف شود؟`, () => {
        router.delete(`${baseUrl}/${row.id}`, { preserveScroll: true });
    });
    };

    return (
        <Card className="mt-8 space-y-6 p-6">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 className="text-base font-semibold text-slate-900 dark:text-slate-100">ثبت‌نام‌ها</h2>
                    <p className="mt-1 text-sm text-slate-500 dark:text-slate-400">
                        ثبت‌نام دستی هر کاربر فعال. با وضعیت «قطعی»، در Adobe کاربر با{' '}
                        <strong>نام کاربری و رمز = موبایل</strong> ساخته و به اتاق کلاس دسترسی view می‌گیرد. اگر خطا
                        آمد، متن خطا را بخوانید یا «وصل Adobe» را دوباره بزنید.{' '}
                        <a href="/admin/course-enrollments/create" className="text-indigo-600 hover:underline">
                            ثبت‌نام از بخش مرکزی
                        </a>
                    </p>
                </div>
                {showAdobeConnect && canUpdate && pendingAdobeCount > 0 ? (
                    <AdminButton
                        type="button"
                        variant="outline"
                        size="sm"
                        disabled={bulkSyncing}
                        onClick={syncAdobeBulk}
                    >
                        <RefreshCw className={`ml-1 h-3.5 w-3.5 ${bulkSyncing ? 'animate-spin' : ''}`} />
                        همگام‌سازی Adobe ({pendingAdobeCount})
                    </AdminButton>
                ) : null}
            </div>

            {canCreate ? (
                <form onSubmit={submitEnrollment} className="space-y-4 rounded-lg border border-slate-200 p-4 dark:border-slate-800">
                    <div className="flex items-center gap-2 text-sm font-medium text-slate-700 dark:text-slate-300">
                        <UserPlus className="h-4 w-4" />
                        ثبت‌نام جدید
                    </div>
                    <div className="grid gap-4 md:grid-cols-2">
                        <FormField label="کاربر" required error={form.errors.user_id}>
                            <Select
                                isDisabled={form.processing || userSelectOptions.length === 0}
                                options={userSelectOptions}
                                placeholder={
                                    userSelectOptions.length === 0 ? 'کاربر فعالی نیست' : undefined
                                }
                                value={findSelectOption(userSelectOptions, form.data.user_id)}
                                onChange={(option) => form.setData('user_id', Number(option?.value ?? 0))}
                            />
                        </FormField>
                        <FormField label="وضعیت" required error={form.errors.status}>
                            <Select
                                isDisabled={form.processing}
                                options={statusSelectOptions}
                                value={findSelectOption(statusSelectOptions, form.data.status)}
                                onChange={(option) => form.setData('status', option?.value ?? '')}
                            />
                        </FormField>
                        <FormField label="مبلغ (ریال)" error={form.errors.price_amount}>
                            <MoneyInput
                                disabled={form.processing}
                                value={String(form.data.price_amount ?? '')}
                                onChange={(value) => form.setData('price_amount', value ? Number(value) : 0)}
                            />
                        </FormField>
                        <FormField label="یادداشت ادمین" className="md:col-span-2" error={form.errors.admin_note}>
                            <Textarea
                                plain
                                rows={2}
                                disabled={form.processing}
                                value={form.data.admin_note}
                                onChange={(e) => form.setData('admin_note', e.target.value)}
                            />
                        </FormField>
                    </div>
                    <AdminButton type="submit" size="sm" disabled={form.processing}>
                        ثبت‌نام
                    </AdminButton>
                </form>
            ) : null}

            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>کاربر</TableHead>
                        {showAdobeConnect ? <TableHead>Adobe</TableHead> : null}
                        <TableHead>وضعیت</TableHead>
                        <TableHead>مبلغ</TableHead>
                        <TableHead>فیش</TableHead>
                        <TableHead className="w-40 text-left">عملیات</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {enrollments.length === 0 ? (
                        <TableEmptyState
                            colSpan={showAdobeConnect ? 6 : 5}
                            title="ثبت‌نامی ثبت نشده"
                            description="از فرم بالا اولین ثبت‌نام را اضافه کنید."
                        />
                    ) : (
                        enrollments.map((row) => (
                            <TableRow key={row.id}>
                                <TableCell className="font-medium text-slate-900 dark:text-slate-100">
                                    <div>{row.user_label}</div>
                                    {row.user_mobile ? (
                                        <div className="mt-0.5 font-mono text-xs text-slate-500" dir="ltr">
                                            {row.user_mobile}
                                        </div>
                                    ) : null}
                                </TableCell>
                                {showAdobeConnect ? (
                                    <TableCell>
                                        {row.status === 'confirmed' ? (
                                            row.adobe_linked ? (
                                                <Badge variant="success">وصل به Adobe</Badge>
                                            ) : (
                                                <Badge variant="secondary">در انتظار Adobe</Badge>
                                            )
                                        ) : (
                                            <span className="text-xs text-slate-400">—</span>
                                        )}
                                    </TableCell>
                                ) : null}
                                <TableCell>
                                    <Badge variant={row.status === 'confirmed' ? 'success' : 'secondary'}>{row.status_label}</Badge>
                                </TableCell>
                                <TableCell dir="ltr" className="text-left font-mono text-sm">
                                    {formatNumberInput(row.price_amount)}
                                </TableCell>
                                <TableCell>
                                    {row.receipt_url ? (
                                        <a
                                            href={row.receipt_url}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="text-xs font-semibold text-indigo-600 hover:underline"
                                        >
                                            مشاهده
                                        </a>
                                    ) : (
                                        <span className="text-xs text-slate-400">—</span>
                                    )}
                                </TableCell>
                                <TableCell>
                                    <div className="flex justify-end gap-2">
                                        {showAdobeConnect && canUpdate && row.status === 'confirmed' ? (
                                            <AdminButton
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                disabled={syncingId === row.id}
                                                onClick={() => syncAdobe(row)}
                                            >
                                                {row.adobe_linked ? 'تازه‌سازی Adobe' : 'وصل Adobe'}
                                            </AdminButton>
                                        ) : null}
                                        {canUpdate && row.status === 'pending' ? (
                                            <>
                                                <AdminButton
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                    onClick={() => updateStatus(row, 'confirmed')}
                                                >
                                                    تأیید
                                                </AdminButton>
                                                <AdminButton
                                                    type="button"
                                                    variant="ghost"
                                                    size="sm"
                                                    onClick={() => rejectEnrollment(row)}
                                                >
                                                    رد
                                                </AdminButton>
                                            </>
                                        ) : null}
                                        {canUpdate && row.status === 'confirmed' ? (
                                            <AdminButton
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                onClick={() => updateStatus(row, 'cancelled')}
                                            >
                                                لغو
                                            </AdminButton>
                                        ) : null}
                                        {canUpdate && row.status === 'cancelled' ? (
                                            <AdminButton
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                onClick={() => updateStatus(row, 'confirmed')}
                                            >
                                                تأیید
                                            </AdminButton>
                                        ) : null}
                                        {canDelete ? (
                                            <AdminButton type="button" variant="ghost" size="sm" onClick={() => removeEnrollment(row)}>
                                                حذف
                                            </AdminButton>
                                        ) : null}
                                    </div>
                                </TableCell>
                            </TableRow>
                        ))
                    )}
                </TableBody>
            </Table>
        </Card>
    );
}
