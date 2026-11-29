<script>
  import { onMount, tick } from 'svelte';
  import { get, post } from '../lib/api.js';
  import { app, prefs, savePrefs, versionOf, bookName, unitOf, refText, toast, isCharacter, refreshGame } from '../lib/state.svelte.js';
  import { go } from '../lib/router.svelte.js';
  import { alignVerses, inRange, versesText } from '../lib/verses.js';
  import { nthReadingDate, monthDay } from '../lib/dates.js';
  import Icon from '../components/Icon.svelte';
  import NoteEditor from '../components/NoteEditor.svelte';
  import VersionSeg from '../components/VersionSeg.svelte';
  import Buddy from '../components/Buddy.svelte';
  import Celebrate from '../components/Celebrate.svelte';

  let { book, chapter, enrollment, day, focus = 0 } = $props();

  const meta = $derived(app.books[book - 1]);
  const valid = $derived(meta && chapter >= 1 && chapter <= meta.chapters);

  let texts = $state([]); // 고른 순서대로 { code, verses }
  let error = $state('');
  let items = $state([]);
  let summary = $state(null);
  let freeDone = $state(false);
  let busy = $state(false);
  let party = $state(null); // 캐릭터 버전의 완료 축하
  let whole = $state(false);
  let fontOpen = $state(false);
  let marks = $state({}); // 절 번호 → 형광펜 색(1~5)
  let picked = $state([]); // 칠하려고 고른 절
  let painting = $state(false);
  let notes = $state([]);
  let editing = $state(null); // { verses, note }

  const selected = $derived(prefs().versions.join(','));
  const planItem = $derived(items.find((i) => i.book === book && i.chapter === chapter));
  const inPlan = $derived(enrollment > 0 && !!planItem);
  const done = $derived(inPlan ? planItem.done : freeDone);
  const position = $derived(items.findIndex((i) => i.book === book && i.chapter === chapter));
  // 같은 날의 아직 안 읽은 다음 항목(뒤에서 찾고, 없으면 앞에서)
  const nextItem = $derived(
    inPlan ? [...items.slice(position + 1), ...items.slice(0, position)].find((i) => !i.done) : null,
  );
  const range = $derived(planItem && !whole ? [planItem.v_from, planItem.v_to] : [0, 0]);
  const rows = $derived(texts.length ? alignVerses(texts.map((t) => inRange(t.verses, ...range))) : []);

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

  const cache = new Map();
  function load(ver) {
    if (!cache.has(ver)) {
      const p = get('/bible/chapter', { ver, book, ch: chapter }).then((r) => r.vs);
      p.catch(() => cache.delete(ver));
      cache.set(ver, p);
    }
    return cache.get(ver);
  }

  onMount(async () => {
    if (!valid) return;
    get('/highlights', { book, ch: chapter })
      .then((r) => (marks = Object.fromEntries(r.highlights)))
      .catch(() => {}); // 연결이 없으면 표시 없이 읽는다
    get('/notes', { book, ch: chapter }).then((r) => (notes = r.notes)).catch(() => {});
    try {
      freeDone = (await get('/read/state', { book, ch: chapter })).done;
      if (enrollment) {
        const r = await get('/day', { e: enrollment, d: day });
        items = r.items;
        summary = r.enrollment;
      }
    } catch (e) {
      toast(e.message);
    }
  });

  $effect(() => {
    const want = selected;
    if (!valid) return;
    const codes = want.split(',');
    Promise.allSettled(codes.map(load)).then((res) => {
      if (prefs().versions.join(',') !== want) return;
      const got = codes.flatMap((code, i) => (res[i].status === 'fulfilled' ? [{ code, verses: res[i].value }] : []));
      const failed = res.find((r) => r.status === 'rejected');
      if (got.length) {
        texts = got;
        error = '';
        if (failed) toast(failed.reason.message);
      } else {
        texts = [];
        error = failed.reason.message;
      }
    });
  });

  async function toggle() {
    busy = true;
    try {
      const res = await post('/read', {
        enrollment_id: inPlan ? enrollment : 0, day_no: inPlan ? day : 0, book, chapter,
        version: prefs().versions[0], on: !done,
      });
      freeDone = res.done;
      if (inPlan) {
        items = res.items;
        summary = res.enrollment;
        if (res.enrollment.status === 'done') toast('통독을 완주했습니다. 축하해요!');
      }
      if (isCharacter()) celebrate(res);
    } catch (e) {
      toast(e.message);
    } finally {
      busy = false;
    }
  }

  function celebrate(res) {
    refreshGame();
    if (!res.done && !inPlan) return;
    const dayDone = inPlan && planItem?.done && items.every((i) => i.done);
    if (!dayDone && !res.reward.earned.length) {
      if (res.reward.capped) toast('오늘 받을 수 있는 열매를 모두 받았어요.');
      return;
    }
    const today = !summary || day === summary.today_day;
    party = {
      reward: res.reward, chapters: dayDone ? items.length : 0,
      title: !dayDone ? '열매를 받았어요!' : today ? '오늘 통독 완료!' : `${day}일차 완료!`,
    };
  }
  const COLORS = ['노랑', '연두', '하늘', '분홍', '보라'];
  const numbers = (v) => Array.from({ length: v.z - v.a + 1 }, (_, i) => v.a + i);
  const colorOf = (v) => numbers(v).map((n) => marks[n]).find(Boolean) ?? 0;
  const isPicked = (v) => numbers(v).some((n) => picked.includes(n));
  const hasMark = $derived(picked.some((n) => marks[n]));

  function pick(v) {
    // 글자를 끌어 선택하는 중이면 건드리지 않는다
    if (String(getSelection())) return;
    const list = numbers(v);
    picked = isPicked(v) ? picked.filter((n) => !list.includes(n)) : [...picked, ...list];
  }
  function pickKey(e, v) {
    if (e.key !== 'Enter' && e.key !== ' ') return;
    e.preventDefault();
    pick(v);
  }
  async function paint(color) {
    painting = true;
    try {
      const res = await post('/highlight', { book, chapter, verses: picked, color });
      marks = Object.fromEntries(res.highlights);
      picked = [];
    } catch (e) {
      toast(e.message);
    } finally {
      painting = false;
    }
  }

  /** 이 줄에서 끝나는 메모(마지막 절 아래에 보여 준다) */
  const notesAt = (row) => notes.filter((n) => { const last = n.verses[n.verses.length - 1]; return last >= row.a && last <= row.z; });
  const quoteOf = (verses) => (texts[0]?.verses ?? []).filter((v) => numbers(v).some((n) => verses.includes(n)));
  const writeNote = () => (editing = { verses: [...picked].sort((a, b) => a - b), note: null });
  function saved(list) {
    notes = list;
    editing = null;
    picked = [];
  }
  // 메모 모아 보기에서 넘어오면 그 절로
  let focused = false;
  $effect(() => {
    if (!focus || focused || !rows.length) return;
    focused = true;
    tick().then(() => document.querySelector(`[data-v="${focus}"]`)?.scrollIntoView({ block: 'center' }));
  });

  /** 지금 읽는 일차의 '오늘' 화면 */
  const dayHome = $derived.by(() => {
    if (!summary || day === summary.today_day) return { href: '#/', label: '오늘 통독을 마쳤어요' };
    const date = nthReadingDate(summary.first_date, summary.weekdays, day);
    return { href: date === app.today ? '#/' : `#/?date=${date}`, label: `${monthDay(date)} 분량을 마쳤어요` };
  });
  const title = $derived(valid ? `${bookName(book)} ${chapter}${unitOf(book)}` : '');
  // 같은 날 분량으로 넘어가면 통독 위치를 이어 간다
  const readHref = (b, c) =>
    `#/read/${b}/${c}${items.some((i) => i.book === b && i.chapter === c) ? `?e=${enrollment}&d=${day}` : ''}`;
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
        <a href={dayHome.href}>{day}일차 · {items.length}곳 중 {position + 1}번째</a>
        <div class="bar"><i style="width:{(items.filter((i) => i.done).length / items.length) * 100}%"></i></div>
      </div>
    {/if}
    <VersionSeg />
  </div>

  {#if error}
    <p class="msg err">{error}</p>
  {:else if !texts.length}
    <p class="muted">본문을 불러오는 중…</p>
  {:else}
    {#if planItem?.v_from}
      <p class="msg">
        통독 범위는 {planItem.v_from}-{planItem.v_to}절입니다.
        <button class="linkbtn" onclick={() => (whole = !whole)}>{whole ? '범위만 보기' : '장 전체 보기'}</button>
      </p>
    {/if}
    <p class="muted small hl-hint">절을 누르면 형광펜으로 칠하거나 메모를 적을 수 있어요.</p>
    {#snippet verse(v)}
      <p data-v={v.a}>
        <span class="mark hl{colorOf(v)}" class:picked={isPicked(v)} role="button" tabindex="0" aria-pressed={isPicked(v)}
          onclick={() => pick(v)} onkeydown={(e) => pickKey(e, v)}><sup>{v.n}</sup>{v.t}</span>
      </p>
    {/snippet}
    <div class="text n{texts.length}">
      {#if texts.length > 1}
        <div class="colhead">{#each texts as t, i (t.code)}<span class="c{i + 1}">{versionOf(t.code)?.name}</span>{/each}</div>
      {/if}
      {#each rows as row (row.a)}
        <div class="vrow">
          {#each texts as t, i (t.code)}
            {@const en = versionOf(t.code)?.lang === 'en'}
            <div class={i ? `cmp c${i + 1}` : 'base'} class:en lang={en ? 'en' : 'ko'}>
              {#each row.cols[i] as v}
                {#if v.h}
                  {#if i}<h3>{v.h}</h3>{:else}<h2>{v.h}</h2>{/if}
                {/if}
                {@render verse(v)}
              {/each}
              {#if i === 0}
                {#each notesAt(row) as n (n.id)}
                  <button class="memo" onclick={() => (editing = { verses: n.verses, note: n })}>
                    <b>메모 · {versesText(n.verses)}</b><span>{n.body}</span>
                  </button>
                {/each}
              {/if}
            </div>
          {/each}
        </div>
      {/each}
    </div>

    <section class="card endbox">
      {#if isCharacter()}
        <div class="read-buddy">
          <Buddy mood={done ? 'rocket' : 'wait'} size={104} />
          <p class="bubble">{done ? '잘했어요!' : '끝까지 읽었으면 눌러 주세요'}</p>
        </div>
      {/if}
      <p>{refText(book, chapter, ...range)}을 다 읽으셨나요?</p>
      {#if inPlan && planItem.round > 1}<p class="round">이 통독에서 {planItem.round}번째 읽는 부분입니다.</p>{/if}
      <button class="readbtn" class:on={done} aria-pressed={done} disabled={busy} onclick={toggle}>
        <span class="ck"></span>{done ? '읽었어요' : isCharacter() ? '다 읽었어요' : '읽음'}
      </button>
      {#if done}
        <div class="after">
          {#if nextItem}
            <a class="btn" href="#/read/{nextItem.book}/{nextItem.chapter}?e={enrollment}&d={day}">다음: {refText(nextItem.book, nextItem.chapter)}</a>
          {:else if inPlan}
            <a class="btn" href={dayHome.href}>{dayHome.label}</a>
          {:else if next}
            <a class="btn" href={readHref(...next)}>다음: {refText(...next)}</a>
          {/if}
        </div>
        <small>잘못 눌렀으면 한 번 더 누르면 취소됩니다.</small>
      {/if}
    </section>
  {/if}
{/if}

{#if picked.length}
  <div class="hl-space"></div>
  <div class="palette" role="toolbar" aria-label="형광펜">
    <span class="count">{picked.length}절</span>
    {#each COLORS as name, i}
      <button class="swatch hl{i + 1}" aria-label="{name}으로 칠하기" title={name} disabled={painting} onclick={() => paint(i + 1)}></button>
    {/each}
    <button class="linkbtn" disabled={painting || !hasMark} onclick={() => paint(0)}>지우기</button>
    <button class="linkbtn" onclick={writeNote}>메모</button>
    <button class="linkbtn" onclick={() => (picked = [])}>닫기</button>
  </div>
{/if}

{#if party}
  <Celebrate {...party} next={dayHome.href} onclose={() => (party = null)} />
{/if}

{#if editing}
  <NoteEditor {book} {chapter} verses={editing.verses} note={editing.note} quote={quoteOf(editing.verses)}
    onsaved={saved} onclose={() => (editing = null)} />
{/if}
