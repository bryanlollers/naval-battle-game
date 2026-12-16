import { LoadingImage } from './imageLoading';

export const skillIconUrl = (skillId: string) => `/skills/${skillId}.webp`;

/** Icon of a battle skill, from public/skills/<skill id>.webp. Decorative: the skill's name is always shown beside it. */
export function SkillIcon({ skillId, className = '' }: { skillId: string; className?: string }) {
    return <LoadingImage src={skillIconUrl(skillId)} className={className} imageClassName="rounded object-cover" />;
}
