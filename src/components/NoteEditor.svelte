<script>
  import { onMount } from 'svelte';
  import { post } from '../lib/api.js';
  import { refText, toast } from '../lib/state.svelte.js';
  import { versesText } from '../lib/verses.js';

  // note 가 있으면 고치기, 없으면 verses 에 새로 쓰기
  let { book, chapter, verses, note = null, quote = [], onsaved, onclose } = $props();
  const MAX = 500;
  const original = note?.body ?? '';
  let body = $state(original);
  let busy = $state(false);
  let dialog;

  onMount(() => dialog.showModal());

  function close() {
    if (body !== original && !confirm('적은 내용을 저장하지 않고 닫을까요?')) return;
    onclose();
  }
  async function send(path, data, message) {
    busy = true;
    try {
      const res = await post(path, data);
      toast(message);
      onsaved(res.notes);
    } catch (e) {
      toast(e.message);
      busy = false;
    }
  }
  function save(e) {
    e.preventDefault();
    if (!body.trim()) return toast('메모를 적어 주세요.');
    send('/note', { id: note?.id, book, chapter, verses, body }, '메모를 저장했습니다.');
  }
  function remove() {
    if (confirm('이 메모를 지울까요?')) send('/note/delete', { id: note.id }, '메모를 지웠습니다.');
  }
</script>

<dialog class="note-dialog" bind:this={dialog} aria-labelledby="note-title" oncancel={(e) => { e.preventDefault(); close(); }}>
  <form onsubmit={save}>
    <h2 id="note-title">{refText(book, chapter)} {versesText(verses)}</h2>
    {#if quote.length}
      <div class="quote">
        {#each quote as v}<p><sup>{v.n}</sup>{v.t}</p>{/each}
      </div>
    {/if}
    <label>
      <span class="sr">묵상 메모</span>
      <textarea bind:value={body} maxlength={MAX} rows="7" placeholder="이 말씀에서 마음에 남은 것을 적어 보세요."></textarea>
    </label>
    <p class="count">{body.length} / {MAX}자</p>
    <div class="note-actions">
      {#if note}<button type="button" class="linkbtn danger" disabled={busy} onclick={remove}>지우기</button>{/if}
      <button type="button" class="btn ghost" onclick={close}>취소</button>
      <button class="btn" disabled={busy || !body.trim()}>저장</button>
    </div>
  </form>
</dialog>
