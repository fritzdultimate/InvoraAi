<div class="invora-profile-wrapper nc">

    <div class="invora-profile-header">
        <div>
            <div class="invora-profile-name">Network by Country</div>
            <div class="invora-profile-meta">See where your members come from and grow into new countries</div>
        </div>
        <a href="{{ route('dashboard.referrals') }}" class="nc-invite">
            <iconify-icon icon="mdi:account-plus-outline"></iconify-icon> Invite
        </a>
    </div>

    @unless ($home)
        <a href="{{ route('profile') }}" class="nc-note">
            <iconify-icon icon="mdi:map-marker-plus-outline"></iconify-icon>
            <span>Add your country to your profile to see how much of your network is international.</span>
            <iconify-icon icon="mdi:chevron-right"></iconify-icon>
        </a>
    @endunless

    <!-- REACH -->
    <div class="nc-panel nc-reach">
        <div class="nc-reach-main">
            <div class="nc-reach-count">{{ $reached }}</div>
            <div>
                <div class="nc-reach-title">{{ $reached === 1 ? 'country' : 'countries' }} reached</div>
                <div class="nc-sub">
                    @if ($milestone['next'])
                        {{ $milestone['left'] }} more to reach <strong>{{ $milestone['next'] }}</strong>
                    @else
                        You have reached the highest level
                    @endif
                </div>
            </div>
        </div>

        <div class="nc-steps">
            @foreach (\App\Services\NetworkCountries::MILESTONES as $needed => $name)
                <div class="nc-step {{ $reached >= $needed ? 'is-done' : '' }} {{ $milestone['current'] === $name ? 'is-current' : '' }} {{ $milestone['next'] === $name ? 'is-next' : '' }}">
                    <span class="nc-step-dot">
                        @if ($reached >= $needed)
                            <iconify-icon icon="mdi:check-bold"></iconify-icon>
                        @else
                            {{ $needed }}
                        @endif
                    </span>
                    <span class="nc-step-name">{{ $name }}</span>
                </div>
            @endforeach
        </div>
    </div>

    <!-- LEVELS -->
    <div class="nc-levels">
        @foreach (range(0, \App\Services\NetworkCountries::LEVELS) as $number)
            <button type="button" wire:click="setLevel({{ $number }})" class="level-tab {{ $level === $number ? 'active' : '' }}">
                {{ $number === 0 ? 'All levels' : 'Level ' . $number }}
            </button>
        @endforeach
    </div>

    <div wire:loading.class="nc-busy" wire:target="setLevel" class="nc-body">

        <!-- STATS -->
        <div class="nc-stats">
            <div class="nc-stat">
                <span class="nc-label">{{ $level ? 'Members in level ' . $level : 'Members in network' }}</span>
                <span class="nc-value">{{ number_format($summary['total']) }}</span>
            </div>
            <div class="nc-stat">
                <span class="nc-label">{{ $level ? 'Countries in level ' . $level : 'Countries' }}</span>
                <span class="nc-value">{{ count($countries) }}</span>
            </div>
            <div class="nc-stat">
                <span class="nc-label">Top country</span>
                <span class="nc-value nc-value--flag">
                    @if ($countries)
                        <x-invora.flag :code="$countries[0]['code']" /> <span>{{ $countries[0]['name'] }}</span>
                    @else
                        —
                    @endif
                </span>
            </div>
            <div class="nc-stat">
                <span class="nc-label">Outside your country</span>
                <span class="nc-value nc-value--green">{{ $abroadShare === null ? '—' : $abroadShare . '%' }}</span>
            </div>
        </div>

        <div class="nc-grid">
            <!-- MAP -->
            <div class="nc-panel nc-map-panel" x-data="ncMap()">
                <div class="nc-panel-head">
                    <span>Your world map</span>
                    <span class="nc-legend">Fewer <i></i> More</span>
                </div>
                <div class="nc-map" wire:ignore x-ref="map" @mousemove="move($event)" @mouseleave="tip = null" @click="pick($event)"></div>
                <div class="nc-tip" x-show="tip" x-cloak :style="`left:${x}px;top:${y}px`">
                    <strong x-text="tip?.name"></strong>
                    <span x-text="tip?.text"></span>
                </div>
                {{-- a new key after each level change runs x-init again, which repaints the map --}}
                <div wire:key="nc-map-{{ md5($mapData->toJson()) }}" x-init="paint(@js($mapData))"></div>
            </div>

            <!-- COUNTRIES -->
            <div class="nc-panel nc-list-panel">
                <div class="nc-panel-head">
                    <span>Countries</span>
                    <span class="nc-sub">{{ count($countries) }}</span>
                </div>

                <div class="nc-list">
                    @forelse ($countries as $i => $row)
                        <button type="button" wire:key="nc-{{ $row['code'] }}" wire:click="showCountry('{{ $row['code'] }}')"
                            class="nc-row {{ $country === $row['code'] ? 'active' : '' }}">
                            <span class="nc-rank">{{ $i + 1 }}</span>
                            <x-invora.flag :code="$row['code']" />
                            <span class="nc-row-main">
                                <span class="nc-row-top">
                                    <span class="nc-name">{{ $row['name'] }}</span>
                                    @if ($row['recent'])
                                        <span class="nc-new" title="Joined in the last 30 days">+{{ $row['recent'] }}</span>
                                    @endif
                                    <span class="nc-count">{{ number_format($row['members']) }}</span>
                                </span>
                                <span class="nc-bar"><i style="width:{{ max(2, $row['share']) }}%"></i></span>
                                <span class="nc-row-foot">
                                    <span>{{ $row['share'] }}%<span class="nc-wide">&nbsp;of members</span></span>
                                    <span><span class="notranslate" translate="no">${{ number_format($row['volume'], 2) }}</span> deposited</span>
                                </span>
                            </span>
                        </button>
                    @empty
                        <div class="nc-empty">
                            <iconify-icon icon="mdi:earth"></iconify-icon>
                            <strong>No countries yet</strong>
                            <span>Countries appear here as your members join and log in.</span>
                        </div>
                    @endforelse

                    @if ($summary['unknown']['members'])
                        <button type="button" wire:click="showCountry('none')" class="nc-row nc-row--none {{ $country === 'none' ? 'active' : '' }}">
                            <span class="nc-rank"></span>
                            <x-invora.flag code="none" />
                            <span class="nc-row-main">
                                <span class="nc-row-top">
                                    <span class="nc-name">Country not set</span>
                                    <span class="nc-count">{{ number_format($summary['unknown']['members']) }}</span>
                                </span>
                                <span class="nc-row-foot"><span>Filled in when they next open Invora</span></span>
                            </span>
                        </button>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <!-- MEMBERS OF ONE COUNTRY -->
    @if ($selected)
        <div class="nc-panel" wire:key="nc-members-{{ $selected['code'] }}-{{ $level }}" x-data x-init="$el.scrollIntoView({ behavior: 'smooth', block: 'nearest' })">
            <div class="nc-panel-head">
                <span class="nc-value--flag"><x-invora.flag :code="$selected['code']" /> <span>{{ $selected['name'] }}</span></span>
                <button type="button" wire:click="closeCountry" class="nc-close" aria-label="Close"><iconify-icon icon="mdi:close"></iconify-icon></button>
            </div>

            <div class="nc-members">
                @foreach ($members as $ref)
                    @php
                        $memberLevel = collect(range(1, 10))->first(fn ($n) => $ref->{"level_{$n}_id"} == auth()->id());
                    @endphp
                    <div class="nc-member" wire:key="nc-member-{{ $ref->id }}">
                        <span class="nc-avatar">{{ mb_strtoupper(mb_substr($ref->user->name, 0, 1)) }}</span>
                        <span class="nc-member-main">
                            <span class="nc-name">{{ $ref->user->name }}</span>
                            <span class="nc-sub">Level {{ $memberLevel }} · Joined {{ $ref->user->created_at->format('M d, Y') }}</span>
                        </span>
                        <span class="status-pill {{ $ref->user->is_active ? 'active' : 'inactive' }}">{{ $ref->user->is_active ? 'Active' : 'Inactive' }}</span>
                    </div>
                @endforeach
            </div>

            <div class="mt-4">{{ $members->links() }}</div>
        </div>
    @endif

    <style>
        /* width 0 + min-width 100%: fills the space but long rows inside can't stretch the page */
        .nc{width:0;min-width:100%}
        .nc>*,.nc .nc-body>*{min-width:0}
        /* the dashboard theme turns every span white */
        .nc span{color:inherit}
        .nc [x-cloak]{display:none}
        .nc .nc-panel{position:relative;padding:20px;border-radius:var(--radius);background:linear-gradient(145deg,rgba(30,35,55,.9),rgba(15,20,35,.95));border:1px solid var(--border);min-width:0}
        .nc .nc-panel-head{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:16px;font-weight:600;color:var(--text-primary)}
        .nc .nc-sub{font-size:12px;font-weight:400;color:var(--text-secondary)}
        .nc .nc-sub strong{color:#4ade80;font-weight:600}
        .nc .nc-invite{display:inline-flex;align-items:center;gap:6px;padding:10px 18px;border-radius:50rem;background:linear-gradient(135deg,#4ade80,#22c55e);color:#04130a;font-size:13px;font-weight:700;white-space:nowrap}
        .nc .nc-invite:hover{color:#04130a;filter:brightness(1.08)}
        .nc .nc-note{display:flex;align-items:center;gap:12px;padding:14px 18px;border-radius:14px;border:1px solid rgba(250,204,21,.25);background:rgba(250,204,21,.07);color:var(--text-primary);font-size:13px}
        .nc .nc-note span{flex:1}
        .nc .nc-note iconify-icon{font-size:20px;color:#facc15}

        .nc .nc-reach{display:flex;align-items:center;gap:36px;background:radial-gradient(circle at 0 0,rgba(34,197,94,.18),transparent 45%),linear-gradient(145deg,rgba(30,35,55,.9),rgba(15,20,35,.95))}
        .nc .nc-reach-main{display:flex;align-items:center;gap:16px;flex-shrink:0}
        .nc .nc-reach-count{font-size:52px;line-height:1;font-weight:800;color:#4ade80;font-variant-numeric:tabular-nums}
        .nc .nc-reach-title{font-size:16px;font-weight:600;color:var(--text-primary)}
        .nc .nc-steps{display:flex;flex:1;min-width:0}
        .nc .nc-step{position:relative;flex:1 1 0;min-width:0;white-space:nowrap;display:flex;flex-direction:column;align-items:center;gap:8px;font-size:12px;color:var(--text-secondary)}
        .nc .nc-step::before{content:"";position:absolute;top:16px;right:50%;width:100%;height:2px;background:rgba(255,255,255,.08)}
        .nc .nc-step:first-child::before{display:none}
        .nc .nc-step.is-done::before{background:#22c55e}
        .nc .nc-step-dot{position:relative;z-index:1;display:grid;place-items:center;width:34px;height:34px;border-radius:50%;background:#1a2136;border:2px solid rgba(255,255,255,.12);font-weight:700}
        .nc .nc-step.is-done .nc-step-dot{background:#22c55e;border-color:#22c55e;color:#04130a}
        .nc .nc-step.is-next .nc-step-dot{border-color:#22c55e;border-style:dashed;color:#4ade80}
        .nc .nc-step.is-current .nc-step-dot{box-shadow:0 0 0 5px rgba(34,197,94,.18)}
        .nc .nc-step.is-current .nc-step-name{color:#4ade80;font-weight:600}

        .nc .nc-levels{display:flex;flex-wrap:wrap;gap:10px}
        .nc .nc-body{display:flex;flex-direction:column;gap:20px;transition:opacity .2s}
        .nc .nc-busy{opacity:.5;pointer-events:none}
        .nc .nc-stats{display:grid;grid-template-columns:repeat(4,1fr);border-radius:var(--radius);border:1px solid var(--border);background:rgba(20,26,44,.9);overflow:hidden}
        .nc .nc-stat{display:flex;flex-direction:column;gap:6px;padding:18px 20px;min-width:0;box-shadow:1px 0 0 var(--border),0 1px 0 var(--border)}
        .nc .nc-label{font-size:12px;color:var(--text-secondary)}
        .nc .nc-value{font-size:22px;font-weight:700;color:var(--text-primary)}
        .nc .nc-value--green{color:#4ade80}
        .nc .nc-value--flag{display:flex;align-items:center;gap:10px;min-width:0}
        .nc .nc-value--flag>span:last-child{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
        .nc .nc-stat .nc-value--flag{font-size:18px;min-height:33px}

        .nc .nc-flag{display:inline-grid;place-items:center;flex-shrink:0;width:32px;height:24px;border-radius:5px;background-size:1600% 1600%;box-shadow:0 0 0 1px rgba(255,255,255,.12)}
        .nc .nc-flag--none{background:rgba(255,255,255,.06);color:var(--text-secondary);font-size:16px}

        .nc .nc-grid{display:grid;grid-template-columns:minmax(0,1.75fr) minmax(300px,1fr);gap:20px;align-items:stretch}
        .nc .nc-map-panel{display:flex;flex-direction:column}
        .nc .nc-map{flex:1;display:flex;align-items:center}
        .nc .nc-map svg{width:100%;height:auto;display:block}
        .nc .nc-map path{fill:#27324c;stroke:#111729;stroke-width:.5;transition:fill .3s}
        .nc .nc-map path[data-on]{cursor:pointer}
        .nc .nc-map path[data-on]:hover{stroke:#fff;stroke-width:.9}
        .nc .nc-legend{display:flex;align-items:center;gap:8px;font-size:11px;font-weight:400;color:var(--text-secondary)}
        .nc .nc-legend i{width:70px;height:6px;border-radius:6px;background:linear-gradient(90deg,#1c5a3c,#4ade80)}
        .nc .nc-tip{position:absolute;z-index:5;display:flex;flex-direction:column;padding:8px 12px;border-radius:10px;background:#050914;border:1px solid var(--border);font-size:12px;color:var(--text-secondary);pointer-events:none;transform:translate(-50%,calc(-100% - 14px));white-space:nowrap}
        .nc .nc-tip[style*="display: none"]{display:none}
        .nc .nc-tip strong{color:var(--text-primary);font-size:13px}

        .nc .nc-list{display:flex;flex-direction:column;gap:4px;max-height:430px;margin:0 -10px;padding:0 4px;overflow-y:auto;scrollbar-width:thin;scrollbar-color:#33405f transparent}
        .nc .nc-row{display:flex;align-items:center;gap:12px;width:100%;padding:10px 8px;border-radius:12px;text-align:left;transition:background .2s}
        .nc .nc-row:hover{background:rgba(255,255,255,.04)}
        .nc .nc-row.active{background:rgba(34,197,94,.12)}
        .nc .nc-rank{width:18px;flex-shrink:0;text-align:center;font-size:12px;font-weight:600;color:var(--text-secondary)}
        .nc .nc-row-main{flex:1;min-width:0;display:flex;flex-direction:column;gap:6px}
        .nc .nc-row-top,.nc .nc-row-foot{display:flex;align-items:center;gap:8px}
        .nc .nc-row-foot{white-space:nowrap;justify-content:space-between;font-size:11px;color:var(--text-secondary)}
        .nc .nc-name{font-size:14px;font-weight:600;color:var(--text-primary);overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
        .nc .nc-count{margin-left:auto;font-size:14px;font-weight:700;color:var(--text-primary);font-variant-numeric:tabular-nums}
        .nc .nc-new{padding:1px 7px;border-radius:50rem;background:rgba(34,197,94,.15);color:#4ade80;font-size:11px;font-weight:600}
        .nc .nc-bar{display:block;height:5px;border-radius:5px;background:rgba(255,255,255,.06);overflow:hidden}
        .nc .nc-bar i{display:block;height:100%;border-radius:5px;background:linear-gradient(90deg,#22c55e,#4ade80)}
        .nc .nc-empty{display:flex;flex-direction:column;align-items:center;gap:6px;padding:50px 20px;text-align:center;font-size:13px;color:var(--text-secondary)}
        .nc .nc-empty iconify-icon{font-size:44px;color:#33405f}
        .nc .nc-empty strong{font-size:15px;color:var(--text-primary)}

        .nc .nc-close{display:grid;place-items:center;width:34px;height:34px;border-radius:50%;background:rgba(255,255,255,.06);color:var(--text-primary);font-size:18px}
        .nc .nc-members{display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:12px}
        .nc .nc-member{display:flex;align-items:center;gap:12px;padding:12px;border-radius:12px;background:rgba(255,255,255,.03);border:1px solid var(--border-soft)}
        .nc .nc-member-main{flex:1;min-width:0;display:flex;flex-direction:column}
        .nc .nc-avatar{display:grid;place-items:center;flex-shrink:0;width:40px;height:40px;border-radius:50%;background:linear-gradient(135deg,#4ade80,#22c55e);color:#04130a;font-weight:700}

        @media (max-width:1100px){
            .nc .nc-grid{grid-template-columns:minmax(0,1fr)}
            .nc .nc-reach{flex-direction:column;align-items:stretch;gap:24px}
        }
        @media (max-width:640px){
            .nc .nc-stats{grid-template-columns:repeat(2,1fr)}
            .nc .nc-stat{padding:14px 16px}
            .nc .nc-panel{padding:16px}
            .nc .nc-levels{flex-wrap:nowrap;overflow-x:auto;scrollbar-width:none}
            .nc .nc-levels .level-tab{flex-shrink:0}
            .nc .nc-step-name{font-size:10px}
            .nc .nc-wide{display:none}
            .nc .nc-step:not(.is-current) .nc-step-name{visibility:hidden}
            .nc .invora-profile-header{gap:14px}
            .nc .nc-step-dot{width:30px;height:30px;font-size:11px}
            .nc .nc-step::before{top:14px}
        }
        @media (prefers-reduced-motion:reduce){.nc *{transition:none!important}}
    </style>

    <script>
        // draws the world from the map data the dashboard already loads, then shades countries by members
        window.ncMap = window.ncMap || function () {
            return {
                data: {}, tip: null, x: 0, y: 0,

                draw() {
                    const map = window.jvm?.Map?.maps?.world_mill_en;
                    if (!map || this.$refs.map.firstChild) return;

                    const paths = Object.entries(map.paths)
                        .map(([code, country]) => `<path data-code="${code}" d="${country.path}"></path>`)
                        .join('');
                    this.$refs.map.innerHTML = `<svg viewBox="0 0 ${map.width} ${map.height}" role="img" aria-label="World map of your members">${paths}</svg>`;
                },

                paint(data) {
                    this.draw();
                    this.data = data;
                    const most = Math.max(1, ...Object.values(data).map((c) => c.members));

                    this.$refs.map.querySelectorAll('path').forEach((path) => {
                        const country = data[path.dataset.code];
                        path.toggleAttribute('data-on', !!country);
                        // square root keeps small countries visible next to a very big one
                        const t = country ? Math.sqrt(country.members / most) : 0;
                        path.style.fill = country ? `hsl(${150 - 8 * t} ${52 + 17 * t}% ${23 + 35 * t}%)` : '';
                    });
                },

                move(event) {
                    const country = this.data[event.target.dataset?.code];
                    if (!country) return this.tip = null;

                    const box = this.$root.getBoundingClientRect();
                    this.x = Math.min(Math.max(event.clientX - box.left, 70), box.width - 70);
                    this.y = event.clientY - box.top;
                    this.tip = { name: country.name, text: country.members.toLocaleString('en-US') + (country.members === 1 ? ' member' : ' members') };
                },

                pick(event) {
                    const code = event.target.dataset?.code;
                    if (this.data[code]) this.$wire.showCountry(code.toLowerCase());
                },
            };
        };
    </script>
</div>
