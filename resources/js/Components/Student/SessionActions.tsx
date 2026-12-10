import { ExternalLink, Play, X } from 'lucide-react';
import { useEffect, useState } from 'react';

type Recording = {
    id: number;
    name: string;
    playback_url: string;
    download_url: string | null;
};

export type SessionVideoPlayerPayload = {
    type: 'iframe' | 'video' | 'link';
    src: string;
};

type SessionLike = {
    title?: string;
    join_url?: string | null;
    adobe_connect_url?: string | null;
    join_label?: string | null;
    join_hint?: string | null;
    adobe_login_hint?: string | null;
    video_player?: SessionVideoPlayerPayload | null;
    recordings?: Recording[];
};

export function SessionActions({ session }: { session: SessionLike }) {
    const [playerOpen, setPlayerOpen] = useState(false);
    const joinUrl = session.join_url ?? session.adobe_connect_url ?? null;
    const recordings = session.recordings ?? [];
    const embeddablePlayer =
        session.video_player && (session.video_player.type === 'iframe' || session.video_player.type === 'video')
            ? session.video_player
            : null;

    useEffect(() => {
        if (!playerOpen) {
            return;
        }

        const onKeyDown = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                setPlayerOpen(false);
            }
        };

        window.addEventListener('keydown', onKeyDown);

        return () => window.removeEventListener('keydown', onKeyDown);
    }, [playerOpen]);

    return (
        <>
            <span className="flex flex-wrap items-center gap-2">
                {embeddablePlayer ? (
                    <>
                        <button
                            type="button"
                            onClick={() => setPlayerOpen(true)}
                            className="inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-primary px-3.5 py-2 text-sm font-semibold text-on-primary transition hover:bg-primary-hover"
                        >
                            <Play className="size-4 fill-current" aria-hidden />
                            {session.join_label ?? 'پخش ویدیو'}
                        </button>
                        {joinUrl ? (
                            <a
                                href={joinUrl}
                                target="_blank"
                                rel="noreferrer"
                                title="باز کردن در تب جدید"
                                className="inline-flex items-center gap-1 rounded-xl border border-slate-200 px-3 py-2 text-xs font-medium text-slate-600 transition hover:border-primary/30 hover:text-primary"
                            >
                                <ExternalLink className="size-3.5" aria-hidden />
                                تب جدید
                            </a>
                        ) : null}
                    </>
                ) : joinUrl ? (
                    <a
                        href={joinUrl}
                        target="_blank"
                        rel="noreferrer"
                        className="rounded-xl bg-primary px-3.5 py-2 text-sm font-semibold text-on-primary transition hover:bg-primary-hover"
                    >
                        {session.join_label ?? 'ورود به کلاس'}
                    </a>
                ) : session.join_hint ? (
                    <span className="max-w-xs text-xs leading-relaxed text-amber-800">{session.join_hint}</span>
                ) : null}
                {session.adobe_login_hint ? (
                    <span className="text-xs text-slate-500">{session.adobe_login_hint}</span>
                ) : null}
                {recordings.map((recording) => (
                    <span key={recording.id} className="flex gap-1">
                        <a
                            href={recording.playback_url}
                            target="_blank"
                            rel="noreferrer"
                            className="rounded-xl border border-primary/25 px-3 py-2 text-sm font-medium text-primary transition hover:bg-primary/5"
                        >
                            {recording.name}
                        </a>
                        {recording.download_url ? (
                            <a
                                href={recording.download_url}
                                target="_blank"
                                rel="noreferrer"
                                className="rounded-xl border border-slate-200 px-3 py-2 text-sm text-slate-600 transition hover:bg-slate-50"
                            >
                                دانلود MP4
                            </a>
                        ) : null}
                    </span>
                ))}
            </span>

            {playerOpen && embeddablePlayer ? (
                <div
                    role="dialog"
                    aria-modal="true"
                    aria-label={session.title ? `پخش ویدیو: ${session.title}` : 'پخش ویدیو'}
                    className="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/75 p-4 backdrop-blur-xs"
                    onClick={() => setPlayerOpen(false)}
                >
                    <div
                        className="w-full max-w-4xl overflow-hidden rounded-2xl bg-slate-900 shadow-2xl ring-1 ring-white/10"
                        onClick={(event) => event.stopPropagation()}
                    >
                        <div className="flex items-center justify-between gap-3 border-b border-white/10 px-4 py-3 text-white">
                            <p className="truncate text-sm font-semibold">{session.title || 'پخش ویدیو جلسه'}</p>
                            <button
                                type="button"
                                onClick={() => setPlayerOpen(false)}
                                className="inline-flex size-8 cursor-pointer items-center justify-center rounded-lg text-slate-300 transition hover:bg-white/10 hover:text-white"
                                aria-label="بستن پخش‌کننده"
                            >
                                <X className="size-4" aria-hidden />
                            </button>
                        </div>
                        <div className="relative aspect-video w-full bg-black">
                            {embeddablePlayer.type === 'iframe' ? (
                                <iframe
                                    src={embeddablePlayer.src}
                                    title={session.title || 'ویدیو جلسه'}
                                    className="size-full border-0"
                                    allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; fullscreen"
                                    allowFullScreen
                                />
                            ) : (
                                <video
                                    src={embeddablePlayer.src}
                                    controls
                                    playsInline
                                    controlsList="nodownload"
                                    className="size-full"
                                />
                            )}
                        </div>
                    </div>
                </div>
            ) : null}
        </>
    );
}

export function enrollmentStatusClass(status: string): string {
    switch (status) {
        case 'confirmed':
            return 'bg-emerald-50 text-emerald-800 ring-emerald-600/15';
        case 'cancelled':
            return 'bg-slate-100 text-slate-600 ring-slate-500/10';
        default:
            return 'bg-amber-50 text-amber-900 ring-amber-600/15';
    }
}

export function attendanceStatusClass(status: string): string {
    switch (status) {
        case 'present':
            return 'bg-emerald-50 text-emerald-800 ring-emerald-600/15';
        case 'late':
            return 'bg-sky-50 text-sky-800 ring-sky-600/15';
        case 'excused':
            return 'bg-violet-50 text-violet-800 ring-violet-600/15';
        default:
            return 'bg-rose-50 text-rose-800 ring-rose-600/15';
    }
}
