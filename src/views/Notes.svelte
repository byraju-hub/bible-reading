<script>
  import { onMount } from 'svelte';
  import { get } from '../lib/api.js';
  import { refText } from '../lib/state.svelte.js';
  import { versesText } from '../lib/verses.js';
  import { shortDate } from '../lib/dates.js';

  let notes = $state([]);
  let total = $state(null);
  let more = $state(false);
  let page = 0;
  let busy = $state(false);
  let error = $state('');

  async function load() {
    busy = true;
    try {
      const res = await get('/notes/all', { page });
      notes = [...notes, ...res.notes];
      ({ total, more } = res);
      page++;
      error = '';
    } catch (e) {
      error = e.message;
    } finally {
      busy = false;
    }
  }
  onMount(load);
</script>

<h1>묵상 메모</h1>
{#if error}<p class="msg err">{error}</p>{/if}
{#if total === null}
  {#if !error}<p class="muted">불러오는 중…</p>{/if}
{:else if !total}
  <p class="muted">아직 메모가 없습니다. 본문에서 절을 누른 뒤 "메모"를 눌러 적어 보세요.</p>
{:else}
  <p class="muted small">모두 {total}개 · 나만 볼 수 있습니다.</p>
  {#each notes as n (n.id)}
    <a class="card note-card" href="#/read/{n.book}/{n.chapter}?v={n.verses[0]}">
      <span class="spread"><b>{refText(n.book, n.chapter)} {versesText(n.verses)}</b><span class="muted small">{shortDate(n.updated_at.slice(0, 10))}</span></span>
      <span class="body">{n.body}</span>
    </a>
  {/each}
  {#if more}<button class="btn ghost block" disabled={busy} onclick={load}>더 보기</button>{/if}
{/if}
