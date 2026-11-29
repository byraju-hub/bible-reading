<script>
  import { onMount } from 'svelte';
  import { get, post } from '../lib/api.js';
  import { app, toast } from '../lib/state.svelte.js';
  import { go } from '../lib/router.svelte.js';
  import { shortDate, weekdayText } from '../lib/dates.js';
  import WeekdayPicker from '../components/WeekdayPicker.svelte';

  let data = $state(null);
  let error = $state('');
  let selected = $state(0);
  let startDate = $state(app.today);
  let weekdays = $state(127);
  let pace = $state('fit');
  let editing = $state(null); // { id, weekdays, pace }
  let custom = $state({ open: false, name: '', scope: 'all', days: 365, books: [] });
  let busy = $state(false);

  async function load() {
    try { data = await get('/plans'); } catch (e) { error = e.message; }
  }
  onMount(load);

  const running = $derived((data?.enrollments ?? []).filter((e) => e.status !== 'done'));
  const finished = $derived((data?.enrollments ?? []).filter((e) => e.status === 'done'));
  const taken = $derived(new Set(running.filter((e) => !e.group_id).map((e) => e.plan_id)));

  async function act(fn) {
    busy = true;
    try { await fn(); } catch (e) { toast(e.message); } finally { busy = false; }
  }
  const start = (plan) => act(async () => {
    await post('/enroll', { plan_id: plan.id, start_date: startDate, weekdays, pace });
    toast(`통독을 시작했습니다: ${plan.name}`);
    go('#/');
  });
  const join = (g) => act(async () => {
    await post('/enroll', { group_id: g.id });
    toast('공동 통독에 참여했습니다.');
    go('#/');
  });
  const change = (e, action, question) => act(async () => {
    if (question && !confirm(question)) return;
    await post('/enroll/update', { id: e.id, action });
    await load();
  });
  const saveWeekdays = () => act(async () => {
    await post('/enroll/update', { id: editing.id, action: 'weekdays', weekdays: editing.weekdays, pace: editing.pace });
    editing = null;
    toast('읽는 요일을 바꿨습니다.');
    await load();
  });
  const create = (ev) => {
    ev.preventDefault();
    act(async () => {
      const { id } = await post('/plans/custom', custom);
      custom.open = false;
      await load();
      selected = id;
      toast('통독표를 만들었습니다. 시작일을 정해 시작하세요.');
    });
  };
  const removePlan = (p) => act(async () => {
    if (!confirm(`'${p.name}' 통독표를 목록에서 지울까요?`)) return;
    await post('/plans/delete', { id: p.id });
    await load();
  });
</script>

<h1>어떻게 읽을까요?</h1>
<p class="muted small">하나를 골라 시작하세요. 여러 개를 함께 진행할 수도 있어요.</p>

{#if error}
  <p class="msg err">{error}</p>
{:else if !data}
  <p class="muted">불러오는 중…</p>
{:else}
  {#if running.length}
    <h2 class="section">진행 중</h2>
    {#each running as e (e.id)}
      <article class="card plan">
        <div class="spread">
          <h3><a href="#/plan/{e.plan_id}?e={e.id}">{e.group_name ?? e.plan_name}</a></h3>
          {#if e.status === 'paused'}<span class="chip gold">일시정지</span>{:else}<span class="chip">{e.percent}%</span>{/if}
        </div>
        <div class="bar"><i style="width:{e.percent}%"></i></div>
        <p class="facts">{weekdayText(e.weekdays)} · 모두 {e.days}일</p>
        {#if e.group}
          <p class="together"><span>참여 <b>{e.group.members}</b>명</span><span>평균 진도 <b>{e.group.average}</b>%</span></p>
        {/if}
        <p class="actions">
          <a href="#/plan/{e.plan_id}?e={e.id}">일정</a>
          {#if e.group_id}
            <a href="#/group/{e.group_id}">참여자 현황</a>
          {/if}
          {#if !e.group_id}
            {#if e.status === 'paused'}
              <button class="linkbtn" disabled={busy} onclick={() => change(e, 'resume')}>다시 시작</button>
            {:else}
              <button class="linkbtn" disabled={busy} onclick={() => change(e, 'pause')}>일시정지</button>
              <button class="linkbtn" aria-expanded={editing?.id === e.id}
                onclick={() => (editing = editing?.id === e.id ? null : { id: e.id, weekdays: e.weekdays, pace: e.pace })}>요일 바꾸기</button>
            {/if}
          {/if}
          <button class="linkbtn danger" disabled={busy}
            onclick={() => change(e, 'remove', '이 통독을 그만둘까요? 읽은 기록은 내 진도에 남습니다.')}>그만두기</button>
        </p>
        {#if editing?.id === e.id}
          <WeekdayPicker bind:weekdays={editing.weekdays} bind:pace={editing.pace} start={e.start_date} planDays={e.plan_days} />
          <p class="small muted">읽은 장은 새 일정에 그대로 표시됩니다.</p>
          <button class="btn block" disabled={busy} onclick={saveWeekdays}>이 요일로 바꾸기</button>
        {/if}
      </article>
    {/each}
  {/if}

  {#if data.groups.length}
    <h2 class="section">공동 통독</h2>
    {#each data.groups as g (g.id)}
      <article class="card plan group">
        <div class="spread"><h3>{g.name}</h3><span class="chip gold">공동 통독</span></div>
        {#if g.description}<p>{g.description}</p>{/if}
        <p class="facts">{g.plan_name} · {weekdayText(g.weekdays)} · {shortDate(g.start_date)}요일 시작 </p>
        <p class="together"><span>참여 <b>{g.members}</b>명</span><span>평균 진도 <b>{g.average}</b>%</span></p>
        {#if g.enrollment_id}
          <p class="actions"><a href="#/plan/{g.plan_id}?e={g.enrollment_id}">참여 중 · 일정 보기</a><a href="#/group/{g.id}">참여자 현황</a></p>
        {:else}
          <button class="btn block" disabled={busy} onclick={() => join(g)}>함께 읽기</button>
        {/if}
      </article>
    {/each}
  {/if}

  <h2 class="section">통독표</h2>
  {#each data.plans as p (p.id)}
    <article class="card plan" class:sel={selected === p.id}>
      <button class="plan-pick" aria-expanded={selected === p.id} onclick={() => { selected = selected === p.id ? 0 : p.id; startDate = app.today; weekdays = 127; pace = 'fit'; }}>
        <span class="spread"><h3>{p.name}</h3><span class="muted small">{p.days}일</span></span>
        <span class="desc">{p.description}</span>
      </button>
      {#if selected === p.id}
        {#if taken.has(p.id)}
          <p class="msg">이미 진행 중인 통독표입니다.</p>
        {:else}
          <label class="inp">시작일<input type="date" bind:value={startDate} /></label>
          <WeekdayPicker bind:weekdays bind:pace start={startDate || app.today} planDays={p.days} />
          <button class="btn block" disabled={busy} onclick={() => start(p)}>이 통독표로 시작</button>
        {/if}
        <p class="actions">
          <a href="#/plan/{p.id}">일정 미리 보기</a>
          {#if p.custom && p.mine}<button class="linkbtn danger" onclick={() => removePlan(p)}>지우기</button>{/if}
        </p>
      {/if}
    </article>
  {/each}

  <article class="card plan">
    <button class="plan-pick" aria-expanded={custom.open} onclick={() => (custom.open = !custom.open)}>
      <span class="spread"><h3>직접 만들기</h3><span class="muted small">＋</span></span>
      <span class="desc">읽을 범위와 기간을 정하면 하루 분량을 고르게 나눕니다.</span>
    </button>
    {#if custom.open}
      <form onsubmit={create}>
        <label class="inp">이름<input bind:value={custom.name} maxlength="60" placeholder="예: 사복음서 30일" /></label>
        <label class="inp">범위
          <select bind:value={custom.scope}>
            <option value="all">성경 전체</option><option value="ot">구약</option><option value="nt">신약</option><option value="books">책 고르기</option>
          </select>
        </label>
        {#if custom.scope === 'books'}
          <div class="pick">
            {#each app.books as b}
              <label><input type="checkbox" value={b.id} bind:group={custom.books} />{b.name}</label>
            {/each}
          </div>
        {/if}
        <label class="inp">기간(일)<input type="number" bind:value={custom.days} min="1" max="1500" required /></label>
        <button class="btn block" disabled={busy}>만들기</button>
      </form>
    {/if}
  </article>

  {#if finished.length}
    <h2 class="section">완주</h2>
    {#each finished as e (e.id)}
      <article class="card plan">
        <div class="spread"><h3><a href="#/plan/{e.plan_id}?e={e.id}">{e.group_name ?? e.plan_name}</a></h3><span class="chip">완주</span></div>
      </article>
    {/each}
  {/if}
{/if}
