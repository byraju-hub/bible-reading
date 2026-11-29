<script>
  import { onMount } from 'svelte';
  import { get, post } from '../../lib/api.js';
  import { app, toast } from '../../lib/state.svelte.js';
  import CharacterUpload from '../../components/CharacterUpload.svelte';

  let form = $state(null);
  let error = $state('');
  onMount(async () => {
    try { form = await get('/admin/settings'); } catch (e) { error = e.message; }
  });
  async function save(e) {
    e.preventDefault();
    try {
      app.site = await post('/admin/settings', form);
      document.title = app.site.site_name;
      toast('저장했습니다.');
    } catch (err) { toast(err.message); }
  }
</script>

{#if error}
  <p class="msg err">{error}</p>
{:else if !form}
  <p class="muted">불러오는 중…</p>
{:else}
  <section class="card pad">
    <form onsubmit={save}>
      <label class="inp">사이트 이름<input bind:value={form.site_name} maxlength="40" required /></label>
      <label class="inp">가입 방식
        <select bind:value={form.join_mode}>
          <option value="open">가입하면 바로 사용</option>
          <option value="approve">관리자 승인 후 사용</option>
          <option value="closed">가입 받지 않음</option>
        </select>
      </label>
      <label class="inp">공지 한 줄 (오늘 화면 위)<input bind:value={form.notice} maxlength="200" /></label>
      <button class="btn block">저장</button>
    </form>
  </section>
  <CharacterUpload />
{/if}
