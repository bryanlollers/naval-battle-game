/** Icon of a battle skill, from public/skills/<skill id>.webp. Decorative: the skill's name is always shown beside it. */
export function SkillIcon({ skillId, className = '' }: { skillId: string; className?: string }) {
    return <img src={`/skills/${skillId}.webp`} alt="" aria-hidden="true" draggable={false} className={`rounded object-cover ${className}`} />;
}
