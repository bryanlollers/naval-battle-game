import { Anchor, CircleHelp, Crown, Gem, Skull, Store, Swords } from 'lucide-react';
import type { ExpeditionNode, NodeType } from './expeditionData';
import { nodeLabels } from './expeditionData';
import { ParchmentEdge, parchment } from '../../shared/ui';
import { Tooltip } from '../../shared/Tooltip';

const icons: Record<NodeType, typeof Swords> = { battle: Swords, elite: Skull, repair: Anchor, boss: Crown, treasure: Gem, event: CircleHelp, shop: Store };

const stateClass: Record<ExpeditionNode['state'], string> = {
    locked: 'border-ink/40 bg-ink/5 text-ink/50',
    available: 'border-ink bg-gold/80 text-ink ring-2 ring-ink/30 enabled:hover:bg-gold',
    active: 'border-ink bg-ink text-gold',
    completed: 'border-ink/60 bg-ink/15 text-ink/70',
    bypassed: 'border-ink/30 text-ink/30 opacity-50',
};

export function ExpeditionMap({ nodes, pending, canSelect, reopenKey, onReopen, onSelect }: {
    nodes: ExpeditionNode[];
    pending: boolean;
    canSelect: boolean;
    reopenKey: string | null;
    onReopen: () => void;
    onSelect: (key: string) => void;
}) {
    const layers = Math.max(...nodes.map((node) => node.layer)) + 1;
    const rows = Math.max(...nodes.map((node) => node.row)) + 1;
    const position = (node: ExpeditionNode) => ({ x: node.type === 'boss' ? 50 : (node.row + 0.5) / rows * 100, y: 100 - (node.layer + 0.5) / layers * 100 });
    const byKey = new Map(nodes.map((node) => [node.key, node]));

    return <section aria-labelledby="voyage-map-heading" className="grid gap-2">
        <h2 id="voyage-map-heading" className="font-display text-xl text-gold">Sea Chart</h2>
        <div className={parchment}>
        <ParchmentEdge />
        <div className="relative mx-auto h-[28rem] max-w-md sm:h-[32rem]">
            <svg className="absolute inset-0 size-full" aria-hidden="true" preserveAspectRatio="none" viewBox="0 0 100 100">
                {nodes.flatMap((node) => node.nextKeys.map((key) => {
                    const next = byKey.get(key);
                    if (!next) return null;
                    const from = position(node);
                    const to = position(next);
                    const travelled = node.state === 'completed' && (next.state === 'completed' || next.state === 'active');
                    return <line key={`${node.key}-${key}`} x1={from.x} y1={from.y} x2={to.x} y2={to.y} vectorEffect="non-scaling-stroke"
                        className={travelled ? 'stroke-maroon' : 'stroke-brass'} strokeWidth={travelled ? 3 : 1.5} strokeDasharray={travelled ? undefined : '4 4'} />;
                }))}
            </svg>
            <ol>
                {nodes.map((node) => {
                    const Icon = icons[node.type];
                    const { x, y } = position(node);
                    const reopen = node.key === reopenKey;
                    const selectable = reopen || (canSelect && node.state === 'available');
                    const label = `${nodeLabels[node.type]}, ${node.state}${node.encounter?.name ? `: ${node.encounter.name}` : ''}`;
                    return <li key={node.key} className="absolute -translate-x-1/2 -translate-y-1/2" style={{ left: `${x}%`, top: `${y}%` }}>
                        <Tooltip label={label}>
                            <button type="button" disabled={!selectable || pending} onClick={() => reopen ? onReopen() : onSelect(node.key)} aria-label={label}
                                className={`grid place-items-center rounded-full border-2 transition-colors enabled:cursor-pointer disabled:cursor-default ${node.type === 'boss' ? 'size-14' : 'size-10'} ${stateClass[node.state]} ${reopen ? 'animate-pulse ring-2 ring-gold' : ''}`}>
                                <Icon className={node.type === 'boss' ? 'size-7' : 'size-5'} aria-hidden="true" />
                            </button>
                        </Tooltip>
                    </li>;
                })}
            </ol>
        </div>
        </div>
        <p className="text-sm text-muted">Pick a glowing destination. Once you set a course, the other branches close behind you.</p>
    </section>;
}
