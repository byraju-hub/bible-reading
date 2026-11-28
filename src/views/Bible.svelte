<script>
  import { app, unitOf } from '../lib/state.svelte.js';
  import { route } from '../lib/router.svelte.js';
  import { get } from '../lib/api.js';
  import { onMount } from 'svelte';

  const selected = $derived(app.books[Number(route.parts[1]) - 1]);
  let read = $state(new Set());
  onMount(async () => {
    try {
      read = new Set((await get('/progress')).chapters.map(([b, c]) => `${b}-${c}`));
    } catch { /* 목차는 읽음 표시 없이도 쓸 수 있다 */ }
  });
</script>

{#if selected}
  <p><a href="#/bible">‹ 성경 목차</a></p>
  <h1>{selected.name}</h1>
  <p class="muted small">칠한 칸은 읽은 적이 있는 {unitOf(selected.id)}입니다.</p>
  <div class="chapters">
    {#each { length: selected.chapters } as _, i}
      <a href="#/read/{selected.id}/{i + 1}" class:read={read.has(`${selected.id}-${i + 1}`)}>{i + 1}</a>
    {/each}
  </div>
{:else}
  <div class="spread title"><h1>성경</h1><a class="chip" href="#/notes">묵상 메모</a></div>
  <p class="muted small">통독표와 상관없이 자유롭게 읽습니다. 여기서 읽은 장도 내 진도에 남습니다.</p>
  {#each [['구약', 0, 39], ['신약', 39, 66]] as [label, a, z]}
    <h2 class="section">{label}</h2>
    <div class="books">
      {#each app.books.slice(a, z) as b}
        <a href={b.chapters === 1 ? `#/read/${b.id}/1` : `#/bible/${b.id}`}><b>{b.name}</b><span>{b.chapters}</span></a>
      {/each}
    </div>
  {/each}
{/if}
