export function HullBar({ hp, max, enemy, label }: { hp: number; max: number; enemy: boolean; label: string }) {
    const percent = max > 0 ? Math.min(100, Math.max(0, hp / max * 100)) : 0;

    return <div className="h-[clamp(3px,.3vw,4px)] w-full overflow-hidden bg-abyss/60" role="meter" aria-label={label}
        aria-valuemin={0} aria-valuemax={enemy ? 100 : max} aria-valuenow={enemy ? Math.round(percent) : hp} aria-valuetext={enemy ? `${Math.round(percent)}%` : undefined}>
        <div className={`h-full transition-[width] duration-300 bg-linear-to-b ${enemy
            ? 'from-hull-enemy to-[color-mix(in_srgb,var(--color-hull-enemy),black_45%)]'
            : 'from-hull-ally to-[color-mix(in_srgb,var(--color-hull-ally),black_45%)]'}`} style={{ width: `${percent}%` }} />
    </div>;
}
