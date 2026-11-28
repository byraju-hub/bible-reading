<script>
  import { onMount } from 'svelte';
  import { get, post } from '../lib/api.js';
  import { app, refText, toast } from '../lib/state.svelte.js';
  import { longDate, shortDate, addDays } from '../lib/dates.js';
  import Icon from '../components/Icon.svelte';

  let data = $state(null);
  let error = $state('');

  async function load() {
    try {
      data = await get('/today');
      app.today = data.today;
    } catch (e) {
      error = e.message;
    }
  }
  onMount(load);

  const link = (e, it, day) => `#/read/${it.book}/${it.chapter}?e=${e.id}&d=${day}`;
  const left = $derived(
    (data?.enrollments ?? []).filter((e) => e.status === 'active').reduce((n, e) => n + e.items.filter((i) => !i.done).length, 0),
  );
  const active = $derived((data?.enrollments ?? []).filter((e) => e.status === 'active'));

  async function update(e, action) {
    if (action === 'reschedule' && !confirm('못 읽은 첫 날이 오늘이 되도록 남은 일정을 뒤로 미룹니다. 계속할까요?')) return;
    try {
      await post('/enroll/update', { id: e.id, action });
      toast(action === 'resume' ? '다시 시작합니다.' : '일정을 다시 짰습니다.');
      await load();
    } catch (err) {
      toast(err.message);
    }
  }
</script>

{#if error}
  <p class="msg err">{error}</p>
{:else if !data}
  <p class="muted">불러오는 중…</p>
{:else}
  <p class="muted small">{longDate(data.today)}</p>
  <h1 class="greet">
    {app.user.name} 님,<br />
    {#if !active.length}함께 읽기를 시작해요{:else if left}오늘은 {left}곳이 남았어요{:else}오늘 읽기를 마쳤어요{/if}
  </h1>
  {#if data.notice}<p class="notice"><Icon name="flag" size={18} />{data.notice}</p>{/if}

  {#each data.enrollments as e (e.id)}
    {@const next = e.items.find((i) => !i.done)}
    <section class="card pad">
      <div class="spread">
        <span class="chip" class:gold={e.group_id}>{e.group_name ?? e.plan_name}</span>
        <a class="muted small" href="#/plan/{e.plan_id}?e={e.id}">{e.show_day >= 1 ? `${e.show_day} / ${e.days}일` : `${e.days}일`} · 일정 보기</a>
      </div>
      {#if e.status === 'paused'}
        <p class="gap">일시정지한 통독입니다.</p>
        <button class="btn ghost block" onclick={() => update(e, 'resume')}>다시 시작</button>
      {:else if e.today_day < 1}
        <p class="gap">{shortDate(addDays(data.today, 1 - e.today_day))}요일에 시작합니다.</p>
      {:else}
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
            <li class="empty">오늘은 읽을 분량이 없습니다.</li>
          {/each}
        </ul>
        {#if next}
          <a class="btn block" href={link(e, next, e.show_day)}>이어서 읽기 · {refText(next.book, next.chapter)}</a>
        {:else if e.items.length}
          <p class="msg center-text">이 날의 읽기를 모두 마쳤어요.</p>
        {/if}
        {#if e.behind > 0}
          <div class="behind">
            <span>{e.behind}일치가 밀려 있어요.</span>
            <span class="links">
              <a href="#/plan/{e.plan_id}?e={e.id}">따라잡기</a>
              {#if !e.group_id}<button class="linkbtn" onclick={() => update(e, 'reschedule')}>일정 다시 짜기</button>{/if}
            </span>
          </div>
        {/if}
      {/if}
      <div class="bar gap" aria-label="진도 {e.percent}%"><i style="width:{e.percent}%"></i></div>
      <p class="muted small right">{e.percent}%</p>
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
