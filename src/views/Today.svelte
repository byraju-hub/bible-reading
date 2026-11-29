<script>
  import { get, post } from '../lib/api.js';
  import { app, refText, toast } from '../lib/state.svelte.js';
  import { route, go } from '../lib/router.svelte.js';
  import { longDate, shortDate, monthDay, fullDate, weekdayName, nthReadingDate } from '../lib/dates.js';
  import Icon from '../components/Icon.svelte';
  import DateStrip from '../components/DateStrip.svelte';

  let data = $state(null);
  let error = $state('');
  let latest = 0;

  const picked = $derived(/^\d{4}-\d{2}-\d{2}$/.test(route.query.date ?? '') ? route.query.date : '');

  async function load(date) {
    const mine = ++latest;
    try {
      const res = await get('/today', date ? { date } : undefined);
      if (mine !== latest) return; // 날짜를 빠르게 넘기면 마지막 것만 쓴다
      data = res;
      error = '';
      app.today = res.today;
    } catch (e) {
      if (mine === latest) error = e.message;
    }
  }
  $effect(() => { load(picked); });

  const isToday = $derived(!data || data.date === data.today);
  const link = (e, it, day) => `#/read/${it.book}/${it.chapter}?e=${e.id}&d=${day}`;
  const active = $derived((data?.enrollments ?? []).filter((e) => e.status === 'active'));
  const left = $derived(active.reduce((n, e) => n + e.items.filter((i) => !i.done).length, 0));
  const total = $derived(active.reduce((n, e) => n + e.items.length, 0));
  const dateOf = (e, day) => nthReadingDate(e.first_date, e.weekdays, day);
  const goDay = (e, day) => {
    const d = dateOf(e, day);
    go(d === data.today ? '#/' : `#/?date=${d}`, true);
  };

  async function update(e, action) {
    if (action === 'reschedule' && !confirm('못 읽은 첫 날부터 다시 이어지도록 남은 일정을 뒤로 미룹니다. 계속할까요?')) return;
    try {
      await post('/enroll/update', { id: e.id, action });
      toast(action === 'resume' ? '다시 시작합니다.' : '일정을 다시 짰습니다.');
      await load(picked);
    } catch (err) {
      toast(err.message);
    }
  }
</script>

{#if error}
  <p class="msg err">{error}</p>
  <button class="btn ghost block" onclick={() => load(picked)}>다시 시도</button>
{:else if !data}
  <p class="muted">불러오는 중…</p>
{:else}
  <p class="todaydate">{fullDate(data.today)} {weekdayName(data.today)}요일</p>
  {#if data.enrollments.length}<DateStrip date={data.date} today={data.today} />{/if}
  <h1 class="greet">
    {#if isToday}
      {app.user.name} 님,<br />
      {#if !active.length}함께 읽기를 시작해요{:else if left}<span class="cheer">오늘은 {left}장만 읽으면 됩니다. 할 수 있어요!</span>{:else if total}오늘 읽기를 마쳤어요{:else}오늘은 쉬어 가는 날이에요{/if}
    {:else}
      {longDate(data.date)} 분량<br />
      {#if left}{left}장이 남아 있어요{:else if total}모두 읽었어요{:else}읽을 분량이 없어요{/if}
    {/if}
  </h1>
  {#if data.notice && isToday}<p class="notice"><Icon name="flag" size={18} />{data.notice}</p>{/if}

  {#each data.enrollments as e (e.id)}
    {@const next = e.items.find((i) => !i.done)}
    <section class="card pad">
      <div class="spread">
        <span class="chip" class:gold={e.group_id}>{e.group_name ?? e.plan_name}</span>
        <a class="muted small" href="#/plan/{e.plan_id}?e={e.id}">{e.show_day ? `${e.show_day} / ${e.days}일차` : `${e.days}일`} · 일정 보기</a>
      </div>
      {#if e.status === 'paused'}
        <p class="gap">일시정지한 통독입니다.</p>
        <button class="btn ghost block" onclick={() => update(e, 'resume')}>다시 시작</button>
      {:else}
        {#if e.date_state === 'read'}
          <ul class="readings">
            {#each e.items as it}
              <li class:done={it.done}>
                <a href={link(e, it, e.show_day)}>
                  <span class="ck" class:on={it.done}></span>
                  <span class="grow">
                    <span class="ref">{refText(it.book, it.chapter, it.v_from, it.v_to)}</span>
                    {#if it.label}<span class="sub">{it.label}</span>{/if}
                  </span>
                  <span class="sr">{it.done ? '읽음' : '아직'}</span>
                </a>
              </li>
            {:else}
              <li class="empty">이 날은 읽을 분량이 없습니다.</li>
            {/each}
          </ul>
          {#if next}
            <a class="btn block" href={link(e, next, e.show_day)}>{isToday ? '이어서 읽기' : '읽기'} · {refText(next.book, next.chapter)}</a>
          {:else if e.items.length}
            <p class="msg center-text">이 날의 읽기를 모두 마쳤어요.</p>
          {/if}
        {:else}
          <p class="gap">
            {#if e.date_state === 'before'}{shortDate(dateOf(e, 1))}요일부터 읽기 시작합니다.
            {:else if e.date_state === 'rest'}쉬는 날입니다.
            {:else}이 날짜는 통독 일정이 끝난 뒤입니다.{/if}
          </p>
          {#if e.date_state !== 'after' && e.next_day}
            <button class="btn ghost block" onclick={() => goDay(e, e.next_day)}>
              다음 분량 보기 · {monthDay(dateOf(e, e.next_day))}
            </button>
          {/if}
        {/if}
        {#if isToday && e.behind > 0}
          <div class="behind">
            <span>{e.behind}일치가 밀려 있어요.</span>
            <span class="links">
              <button class="linkbtn" onclick={() => goDay(e, e.first_open)}>밀린 날 읽기</button>
              {#if !e.group_id}<button class="linkbtn" onclick={() => update(e, 'reschedule')}>일정 다시 짜기</button>{/if}
            </span>
          </div>
        {/if}
      {/if}
      <div class="bar gap" aria-label="진도 {e.percent}%"><i style="width:{e.percent}%"></i></div>
      {#if e.group}
        <div class="spread">
          <p class="together"><span>함께 읽는 <b>{e.group.members}</b>명</span><span>평균 <b>{e.group.average}</b>%</span><a href="#/group/{e.group_id}">참여자 보기</a></p>
          <p class="muted small right">나 {e.percent}%</p>
        </div>
      {:else}
        <p class="muted small right">{e.percent}%</p>
      {/if}
    </section>
  {:else}
    <section class="card pad">
      <p>진행 중인 통독이 없습니다. 성경 순서, 맥체인, 역사순 가운데 골라 보세요.</p>
      <a class="btn block gap" href="#/plans">통독표 고르기</a>
    </section>
  {/each}

  <div class="stats3">
    <div class="card stat"><span>연속</span><b>{data.stats.streak}<small>일</small></b></div>
    <div class="card stat"><span>읽은 날</span><b>{data.stats.days}<small>일</small></b></div>
    <div class="card stat"><span>읽은 장</span><b>{data.stats.chapters.toLocaleString()}</b></div>
  </div>
{/if}
