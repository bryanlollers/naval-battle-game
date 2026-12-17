import { Spinner, useImageLoaded } from './imageLoading';

/**
 * A captain's portrait: public/characters/{captainId}.webp (512px), or the 256px copy in characters/small for cards and
 * lists. Decorative: show the captain's name beside it.
 */
export function CaptainPortrait({ captainId, small = false, className = '' }: { captainId: string; small?: boolean; className?: string }) {
    const url = `/characters/${small ? 'small/' : ''}${captainId}.webp`;
    const loaded = useImageLoaded(url);

    return <div className={`grid aspect-square place-items-center bg-contain bg-center bg-no-repeat ${className}`} aria-hidden="true"
        style={{ backgroundImage: loaded ? `url(${url})` : undefined }}>
        {!loaded && <Spinner className="size-6" />}
    </div>;
}
