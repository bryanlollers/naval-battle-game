import { useEffect, useRef, useState } from 'react';
import { BookOpen } from 'lucide-react';
import { SkillIcon } from '../../shared/SkillIcon';
import { Button } from '../../shared/ui';
import type { CaptainSkill } from './catalog';

export interface SkillOption {
    skill: CaptainSkill;
    /** Why the active ship cannot activate it now; null when it can. */
    blocker: string | null;
}

interface SkillPopupProps {
    skills: SkillOption[];
    onChoose: (skill: CaptainSkill) => void;
    onClose: () => void;
}

/** The loadout. Consumed and ineligible skills stay listed, disabled, with the reason. Picking a skill only selects it; Confirm activates it. */
export function SkillPopup({ skills, onChoose, onClose }: SkillPopupProps) {
    const first = useRef<HTMLButtonElement>(null);
    const [picked, setPicked] = useState<CaptainSkill | null>(null);
    useEffect(() => first.current?.focus(), []);

    // The faction skill always comes first, in its own slot.
    const ordered = [...skills].sort((a, b) => Number(b.skill.faction !== null) - Number(a.skill.faction !== null));

    return <div role="dialog" aria-labelledby="skill-popup-heading" data-scroll-lock
        className="absolute top-1/2 left-1/2 z-10 grid max-h-[calc(100%-1rem)] w-[26rem] max-w-[calc(100%-1rem)] -translate-x-1/2 -translate-y-1/2 gap-2 overflow-y-auto bg-deep/85 p-3">
        <h2 id="skill-popup-heading" className="flex items-center gap-2 text-lg font-bold"><BookOpen className="size-5 shrink-0 text-gold" aria-hidden="true" /> Skills</h2>
        <ul className="grid gap-1.5">
            {ordered.map(({ skill, blocker }, index) => <li key={skill.id}>
                <button ref={index === 0 ? first : undefined} type="button" disabled={blocker !== null} aria-pressed={picked?.id === skill.id}
                    onClick={() => setPicked(picked?.id === skill.id ? null : skill)}
                    className="flex w-full items-start gap-3 border border-line bg-raised px-3 py-2 text-left enabled:hover:border-gold disabled:opacity-50 aria-pressed:border-gold aria-pressed:bg-[color-mix(in_srgb,var(--color-gold)_15%,var(--color-raised))]">
                    <SkillIcon skillId={skill.id} className="size-12 shrink-0" />
                    <span className="grid gap-0.5">
                        <strong className="text-sm">{skill.name}</strong>
                        <span className="font-body text-xs text-muted">{skill.description}</span>
                        {blocker && <span className="text-xs font-semibold text-enemy">{blocker}</span>}
                    </span>
                </button>
            </li>)}
        </ul>
        <div className="grid grid-cols-2 gap-2">
            <Button className="rounded-none!" onClick={onClose}>Cancel</Button>
            <Button variant="confirm" className="rounded-none!" disabled={picked === null} onClick={() => picked && onChoose(picked)}>Confirm</Button>
        </div>
    </div>;
}
