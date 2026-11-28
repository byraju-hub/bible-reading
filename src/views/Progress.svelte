<script>
  import { onMount } from 'svelte';
  import { get } from '../lib/api.js';
  import { app } from '../lib/state.svelte.js';
  import { weekday, addDays } from '../lib/dates.js';
  import Cycles from '../components/Cycles.svelte';

  let data = $state(null);
  let error = $state('');
  let month = $state(app.today.slice(0, 7));

  async function load() {
    try { data = await get('/progress'); } catch (e) { error = e.message; }
  }
  onMount(load);

  const counts = $derived(new Map((data?.chapters ?? []).map(([b, c, n]) => [`${b}-${c}`, n])));

  function shift(m, step) {
    const [y, mm] = m.split('-').map(Number);
    return new Date(Date.UTC(y, mm - 1 + step, 1)).toISOString().slice(0, 7);
  }
  const days = $derived.by(() => {
    const first = `${month}-01`;
    const out = Array(weekday(first)).fill(null);
    for (let d = first; d.startsWith(month); d = addDays(d, 1)) out.push(d);
    return out;
  });
  const level = (n) => (!n ? 0 : n <= 2 ? 1 : n <= 4 ? 2 : 3);
</script>

<div class="spread title"><h1>지금까지 읽은 말씀</h1><a class="chip" href="#/notes">묵상 메모</a></div>
{#if error}
  <p class="msg err">{error}</p>
{:else if !data}
  <p class="muted">불러오는 중…</p>
{:else}
  <dl class="sum">
    <div><dt>읽은 장 / 1,189</dt><dd>{data.stats.chapters.toLocaleString()}</dd></div>
    <div><dt>연속</dt><dd>{data.stats.streak}일</dd></div>
    <div><dt>읽은 날</dt><dd>{data.stats.days}일</dd></div>
    <div><dt>완독</dt><dd>{data.stats.completions}회</dd></div>
  </dl>

  <div class="progress-cols">
    <section>
      {#each [['구약', 0, 39], ['신약', 39, 66]] as [label, a, z]}
        <h2 class="section">{label}</h2>
        <div class="grid66">
          {#each app.books.slice(a, z) as b}
            <a class="bk" href="#/bible/{b.id}">
              <span title={b.name}>{b.abbr}</span>
              <span class="cells" role="img"
                aria-label="{b.name} {b.chapters}장 중 {Array.from({ length: b.chapters }, (_, i) => counts.has(`${b.id}-${i + 1}`)).filter(Boolean).length}장 읽음">
                {#each { length: b.chapters } as _, i}
                  {@const n = counts.get(`${b.id}-${i + 1}`) ?? 0}
                  <i class:r={n === 1} class:r2={n > 1}></i>
                {/each}
              </span>
            </a>
          {/each}
        </div>
      {/each}
      <p class="legend"><span><i></i>아직</span><span><i class="r"></i>한 번</span><span><i class="r2"></i>두 번 이상</span></p>
    </section>

    <aside>
      <Cycles cycles={data.cycles} current={data.current} onrestart={load} />
      <section class="card pad cal">
        <div class="spread">
          <button class="icbtn" aria-label="이전 달" onclick={() => (month = shift(month, -1))}>‹</button>
          <b>{month.slice(0, 4)}년 {Number(month.slice(5))}월</b>
          <button class="icbtn" aria-label="다음 달" disabled={month >= app.today.slice(0, 7)} onclick={() => (month = shift(month, 1))}>›</button>
        </div>
        <div class="g">
          {#each '일월화수목금토' as w}<span class="w">{w}</span>{/each}
          {#each days as d}
            {#if d}
              <span class="d l{level(data.calendar[d])}" class:today={d === app.today} title="{data.calendar[d] ?? 0}장">{Number(d.slice(8))}</span>
            {:else}<span></span>{/if}
          {/each}
        </div>
      </section>
      {#if data.enrollments.length}
        <section class="card pad">
          {#each data.enrollments as e}
            <a class="plist" href="#/plan/{e.plan_id}?e={e.id}">
              <span class="spread"><b>{e.group_name ?? e.plan_name}</b><span>{e.percent}%</span></span>
              <span class="bar"><i style="width:{e.percent}%"></i></span>
            </a>
          {/each}
        </section>
      {/if}
    </aside>
  </div>
{/if}
