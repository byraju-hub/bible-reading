<script>
  import { onMount } from 'svelte';
  import { get, post } from '../lib/api.js';
  import { app, prefs, savePrefs, bookName, unitOf, refText, toast } from '../lib/state.svelte.js';
  import { go } from '../lib/router.svelte.js';
  import { alignVerses, inRange } from '../lib/verses.js';
  import Icon from '../components/Icon.svelte';

  let { book, chapter, enrollment, day } = $props();

  const meta = $derived(app.books[book - 1]);
  const valid = $derived(meta && chapter >= 1 && chapter <= meta.chapters);

  let base = $state(null);
  let other = $state([]);
  let loadedVersion = $state('none');
  let error = $state('');
  let items = $state([]);
  let summary = $state(null);
  let freeDone = $state(false);
  let busy = $state(false);
  let whole = $state(false);
  let fontOpen = $state(false);

  const compare = $derived(prefs().compare);
  const planItem = $derived(items.find((i) => i.book === book && i.chapter === chapter));
  const inPlan = $derived(enrollment > 0 && !!planItem);
  const done = $derived(inPlan ? planItem.done : freeDone);
  const position = $derived(items.findIndex((i) => i.book === book && i.chapter === chapter));
  // 같은 날의 아직 안 읽은 다음 항목(뒤에서 찾고, 없으면 앞에서)
  const nextItem = $derived(
    inPlan ? [...items.slice(position + 1), ...items.slice(0, position)].find((i) => !i.done) : null,
  );
  const range = $derived(planItem && !whole ? [planItem.v_from, planItem.v_to] : [0, 0]);
  const rows = $derived(
    base ? alignVerses(inRange(base, ...range), loadedVersion === 'none' ? [] : inRange(other, ...range)) : [],
  );

  const prev = $derived(neighbor(-1));
  const next = $derived(neighbor(1));
  function neighbor(step) {
    if (!valid) return null;
    let b = book;
    let c = chapter + step;
    if (c < 1) { b -= 1; c = app.books[b - 1]?.chapters; }
    else if (c > meta.chapters) { b += 1; c = 1; }
    return b >= 1 && b <= 66 ? [b, c] : null;
  }

  const load = (ver) => get('/bible/chapter', { ver, book, ch: chapter }).then((r) => r.vs);

  onMount(async () => {
    if (!valid) return;
    try {
      base = await load('krv');
    } catch (e) {
      error = e.message;
      return;
    }
    try {
      if (enrollment) {
        const r = await get('/day', { e: enrollment, d: day });
        items = r.items;
        summary = r.enrollment;
      } else {
        freeDone = (await get('/read/state', { book, ch: chapter })).done;
      }
    } catch (e) {
      toast(e.message);
    }
  });

  $effect(() => {
    const ver = compare;
    if (!valid) return;
    if (ver === 'none') {
      loadedVersion = 'none';
      other = [];
      return;
    }
    load(ver).then((vs) => {
      if (prefs().compare !== ver) return;
      other = vs;
      loadedVersion = ver;
    }).catch((e) => toast(e.message));
  });

  async function toggle() {
    busy = true;
    try {
      const res = await post('/read', {
        enrollment_id: inPlan ? enrollment : 0, day_no: inPlan ? day : 0, book, chapter,
        version: compare === 'none' ? 'krv' : compare, on: !done,
      });
      if (inPlan) {
        items = res.items;
        summary = res.enrollment;
        if (res.enrollment.status === 'done') toast('통독을 완주했습니다. 축하해요!');
      } else {
        freeDone = res.done;
      }
    } catch (e) {
      toast(e.message);
    } finally {
      busy = false;
    }
  }

  const NAMES = { easy: '쉬운성경', niv: 'NIV' };
  const title = $derived(valid ? `${bookName(book)} ${chapter}${unitOf(book)}` : '');
  const readHref = (b, c) => `#/read/${b}/${c}`;
</script>

{#if !valid}
  <p class="msg err">없는 본문입니다. <a href="#/bible">성경 목차로</a></p>
{:else}
  <div class="rd-head">
    <div class="rd-title">
      <button class="icbtn" aria-label="이전 장" disabled={!prev} onclick={() => prev && go(readHref(...prev))}><Icon name="back" /></button>
      <h1><a href="#/bible/{book}">{title}</a></h1>
      <button class="icbtn" aria-label="다음 장" disabled={!next} onclick={() => next && go(readHref(...next))}><Icon name="next" /></button>
      <button class="icbtn" aria-label="글자 크기" aria-expanded={fontOpen} onclick={() => (fontOpen = !fontOpen)}><Icon name="aa" /></button>
    </div>
    {#if fontOpen}
      <div class="font-ctl">
        <button onclick={() => savePrefs({ font: Math.max(15, prefs().font - 1) })} aria-label="글자 작게">가−</button>
        <span>{prefs().font}</span>
        <button onclick={() => savePrefs({ font: Math.min(24, prefs().font + 1) })} aria-label="글자 크게">가+</button>
      </div>
    {/if}
    {#if inPlan}
      <div class="rd-prog">
        <a href="#/">{day}일차 · {items.length}곳 중 {position + 1}번째</a>
        <div class="bar"><i style="width:{(items.filter((i) => i.done).length / items.length) * 100}%"></i></div>
      </div>
    {/if}
    <div class="seg" role="group" aria-label="대조 역본">
      {#each [['none', '대조 없음'], ['easy', '쉬운성경'], ['niv', 'NIV']] as [v, label]}
        <button class:on={compare === v} aria-pressed={compare === v} onclick={() => savePrefs({ compare: v })}>{label}</button>
      {/each}
    </div>
  </div>

  {#if error}
    <p class="msg err">{error}</p>
  {:else if !base}
    <p class="muted">본문을 불러오는 중…</p>
  {:else}
    {#if planItem?.v_from}
      <p class="msg">
        통독 범위는 {planItem.v_from}-{planItem.v_to}절입니다.
        <button class="linkbtn" onclick={() => (whole = !whole)}>{whole ? '범위만 보기' : '장 전체 보기'}</button>
      </p>
    {/if}
    <div class="text" class:two={loadedVersion !== 'none'}>
      {#if loadedVersion !== 'none'}
        <div class="colhead"><span>개역개정</span><span>{NAMES[loadedVersion]}</span></div>
      {/if}
      {#each rows as row (row.a)}
        <div class="vrow">
          <div class="base">
            {#each row.base as v}
              {#if v.h}<h2>{v.h}</h2>{/if}
              <p><sup>{v.n}</sup>{v.t}</p>
            {/each}
          </div>
          {#if loadedVersion !== 'none'}
            <div class="cmp" class:en={loadedVersion === 'niv'} lang={loadedVersion === 'niv' ? 'en' : 'ko'}>
              {#each row.other as v}
                {#if v.h}<h3>{v.h}</h3>{/if}
                <p><sup>{v.n}</sup>{v.t}</p>
              {/each}
            </div>
          {/if}
        </div>
      {/each}
    </div>

    <section class="card endbox">
      <p>{refText(book, chapter, ...range)}을 다 읽으셨나요?</p>
      <button class="readbtn" class:on={done} aria-pressed={done} disabled={busy} onclick={toggle}>
        <span class="ck"></span>{done ? '읽었어요' : '읽음'}
      </button>
      {#if done}
        <div class="after">
          {#if nextItem}
            <a class="btn" href="#/read/{nextItem.book}/{nextItem.chapter}?e={enrollment}&d={day}">다음: {refText(nextItem.book, nextItem.chapter)}</a>
          {:else if inPlan}
            <a class="btn" href={summary && day !== summary.today_day ? `#/plan/${summary.plan_id}?e=${summary.id}` : '#/'}>
              {summary && day !== summary.today_day ? `${day}일차를 마쳤어요 · 일정 보기` : '오늘 통독을 마쳤어요'}
            </a>
          {:else if next}
            <a class="btn" href={readHref(...next)}>다음: {refText(...next)}</a>
          {/if}
        </div>
        <small>잘못 눌렀으면 한 번 더 누르면 취소됩니다.</small>
      {/if}
    </section>
  {/if}
{/if}
