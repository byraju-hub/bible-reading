<script>
  import { onMount, tick } from 'svelte';
  import { get } from '../lib/api.js';
  import { bookName, unitOf } from '../lib/state.svelte.js';
  import { nthReadingDate, shortDate, weekdayText } from '../lib/dates.js';

  let { id, enrollment } = $props();
  let data = $state(null);
  let error = $state('');
  let from = $state(1);
  const SIZE = 31;

  onMount(async () => {
    try {
      data = await get('/plans/show', enrollment ? { e: enrollment } : { id });
      const e = data.enrollment;
      if (e) {
        // 밀린 날이 있으면 그 날부터, 아니면 오늘 근처부터
        const focus = e.behind ? e.first_open : Math.min(Math.max(e.today_day, 1), e.days);
        from = Math.floor((focus - 1) / SIZE) * SIZE + 1;
        await tick();
        if (focus > from + 3) document.getElementById(`day-${focus}`)?.scrollIntoView({ block: 'center' });
      }
    } catch (err) {
      error = err.message;
    }
  });

  const e = $derived(data?.enrollment);
  const total = $derived(data?.schedule.length ?? 0);
  const shown = $derived(
    (data?.schedule ?? []).slice(from - 1, from - 1 + SIZE).map((items, i) => ({ d: from + i, items })),
  );
  const label = ([b, c, vf, vt]) => `${bookName(b)} ${c}${vf ? `:${vf}-${vt}` : unitOf(b)}`;
</script>

{#if error}
  <p class="msg err">{error}</p>
{:else if !data}
  <p class="muted">불러오는 중…</p>
{:else}
  <p><a href="#/plans">‹ 통독표</a></p>
  <h1>{e?.group_name ?? data.plan.name}</h1>
  <p class="muted small">{data.plan.description}</p>
  {#if e && e.weekdays !== 127}
    <p class="small">읽는 요일: {weekdayText(e.weekdays)} · 마치는 날 {shortDate(nthReadingDate(e.first_date, e.weekdays, e.days))}요일</p>
  {/if}
  {#if e}
    <div class="bar"><i style="width:{e.percent}%"></i></div>
    <p class="muted small">{e.done.toLocaleString()} / {e.total.toLocaleString()} 읽음 · {e.percent}%{e.behind ? ` · ${e.behind}일 밀림` : ''}</p>
  {/if}

  <div class="pager">
    <button class="btn ghost" disabled={from <= 1} onclick={() => (from -= SIZE)}>이전</button>
    <label>
      <span class="sr">구간</span>
      <select bind:value={from}>
        {#each { length: Math.ceil(total / SIZE) } as _, i}
          <option value={i * SIZE + 1}>{i * SIZE + 1}–{Math.min((i + 1) * SIZE, total)}일차</option>
        {/each}
      </select>
    </label>
    <button class="btn ghost" disabled={from + SIZE > total} onclick={() => (from += SIZE)}>다음</button>
  </div>

  <ol class="schedule card">
    {#each shown as { d, items } (d)}
      {@const complete = e && items.length && items.every((i) => i[4])}
      <li id="day-{d}" class:today={e && d === e.today_day} class:late={e && d < e.today_day && !complete && items.length}>
        <div class="day">
          <b>{d}</b>
          {#if e && e.status !== 'paused'}<span>{shortDate(nthReadingDate(e.first_date, e.weekdays, d))}</span>{/if}
        </div>
        <div class="refs">
          {#each items as it}
            <a href="#/read/{it[0]}/{it[1]}{e ? `?e=${e.id}&d=${d}` : ''}" class:done={it[4]}>{label(it)}</a>
          {:else}
            <span class="muted small">쉬는 날</span>
          {/each}
        </div>
        {#if complete}<span class="ck on" aria-label="완료"></span>{/if}
      </li>
    {/each}
  </ol>
{/if}
