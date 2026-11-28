<script>
  import { onMount } from 'svelte';
  import { get, post } from '../../lib/api.js';
  import { toast } from '../../lib/state.svelte.js';

  let plans = $state(null);
  let error = $state('');
  let upload = $state({ name: '', description: '', csv: '' });
  let fileInput = $state();

  async function load() {
    try { plans = (await get('/admin/plans')).plans; } catch (e) { error = e.message; }
  }
  onMount(load);

  async function save(p, change) {
    try {
      await post('/admin/plan', { ...p, ...change });
      await load();
    } catch (e) { toast(e.message); }
  }
  async function pick(e) {
    const file = e.target.files[0];
    if (!file) return;
    const buf = await file.arrayBuffer();
    // 엑셀에서 저장한 CSV 는 EUC-KR 인 경우가 많다
    try { upload.csv = new TextDecoder('utf-8', { fatal: true }).decode(buf); }
    catch { upload.csv = new TextDecoder('euc-kr').decode(buf); }
  }
  async function send(e) {
    e.preventDefault();
    try {
      const r = await post('/admin/plan/upload', upload);
      toast(`${r.days}일 통독표를 올렸습니다.`);
      upload = { name: '', description: '', csv: '' };
      fileInput.value = '';
      await load();
    } catch (err) { toast(err.message); }
  }
</script>

{#if error}
  <p class="msg err">{error}</p>
{:else if !plans}
  <p class="muted">불러오는 중…</p>
{:else}
  <section class="card tbl-wrap">
    <table class="tbl">
      <thead><tr><th>이름</th><th class="num">일</th><th class="num">참여</th><th>순서</th><th>공개</th></tr></thead>
      <tbody>
        {#each plans as p (p.id)}
          <tr>
            <td>{p.name}</td><td class="num">{p.days}</td><td class="num">{p.members}</td>
            <td><input class="order" type="number" value={p.sort} aria-label="{p.name} 순서" onchange={(e) => save(p, { sort: Number(e.target.value) })} /></td>
            <td><input type="checkbox" checked={!!p.is_public} aria-label="{p.name} 공개" onchange={(e) => save(p, { is_public: e.target.checked })} /></td>
          </tr>
        {/each}
      </tbody>
    </table>
  </section>
  <section class="card pad">
    <h2>CSV 로 통독표 올리기</h2>
    <p class="muted small">
      열 순서: <code>일차,순번,책,장,시작절,끝절,구역</code>. 책은 번호(1~66)나 이름(창세기, 창)으로 적고, 절은 비우면 장 전체입니다.
    </p>
    <pre>1,1,창세기,1,,,{'\n'}1,2,마,1,,,{'\n'}2,1,창,2,1,17,</pre>
    <form onsubmit={send}>
      <label class="inp">이름<input bind:value={upload.name} required maxlength="60" /></label>
      <label class="inp">설명<input bind:value={upload.description} maxlength="255" /></label>
      <label class="inp">CSV 파일<input type="file" accept=".csv,text/csv" bind:this={fileInput} onchange={pick} required /></label>
      <button class="btn block" disabled={!upload.csv}>올리기</button>
    </form>
  </section>
{/if}
