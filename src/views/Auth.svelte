<script>
  import { post } from '../lib/api.js';
  import { app, setUser } from '../lib/state.svelte.js';
  import { go, keepInvite, route } from '../lib/router.svelte.js';
  import { onMount } from 'svelte';
  import { get } from '../lib/api.js';
  import Icon from '../components/Icon.svelte';
  import Footer from '../components/Footer.svelte';

  let { mode } = $props();
  let form = $state({ username: '', password: '', password2: '', name: '', group_name: '', remember: true });
  let error = $state('');
  let busy = $state(false);
  let pending = $state(false);
  // 통독방 가입 링크(#/join?g=번호&k=코드)로 들어왔을 때
  const roomId = Number(route.query.g ?? 0);
  // 로그인과 회원가입 사이를 오가도 방 정보가 남게
  const invite = roomId ? `?${new URLSearchParams({ g: roomId, k: route.query.k ?? '' })}` : '';
  let room = $state(null);
  onMount(async () => {
    if (!roomId) return;
    try { room = (await get('/rooms/public', { id: roomId, code: route.query.k ?? '' })).room; } catch { room = null; }
  });

  async function submit(e) {
    e.preventDefault();
    error = '';
    if (mode === 'join' && form.password !== form.password2) {
      error = '비밀번호 확인이 다릅니다.';
      return;
    }
    busy = true;
    try {
      const res = await post(mode === 'join' ? '/auth/join' : '/auth/login', form);
      if (res.pending) pending = true;
      else {
        await setUser(res.user);
        // 통독방 링크로 들어왔다면 화면 틀(App)이 로그인 직후 그 방에 넣어 준다
        go(mode === 'join' && !roomId ? '#/plans' : '#/', true);
      }
    } catch (err) {
      error = err.message;
    } finally {
      busy = false;
    }
  }
</script>

<main class="auth">
  <div class="logo"><Icon name="book" size={28} /></div>
  {#if pending}
    <h1>가입 신청을 받았어요</h1>
    <p class="muted">관리자가 승인하면 로그인할 수 있습니다.</p>
    <a class="btn block" href="#/login{invite}" onclick={() => (pending = false)}>로그인 화면으로</a>
  {:else}
    <h1>{#if mode === 'join'}회원가입{:else}말씀과 함께하는<br />하루를 시작해요{/if}</h1>
    <p class="muted"><b class="sitename">{app.site.site_name}</b><br />로그인하면 읽은 곳이 저장됩니다.</p>
    {#if room}
      <p class="room-note"><b>{room.name}</b> 통독방에 {mode === 'join' ? '가입하면 바로 함께 읽어요' : '들어갑니다'}.{room.description ? ` ${room.description}` : ''}</p>
    {/if}
    {#if app.site.raju}
      <a class="btn block" href={app.site.raju.login_url} onclick={() => roomId && keepInvite(roomId, route.query.k ?? '')}>교회 통합 로그인으로 계속</a>
      <p class="alt small">교회 홈페이지와 같은 계정으로 로그인합니다.<br />처음이면 그쪽에서 가입해 주세요.</p>
    {:else if mode === 'join' && app.site.join_mode === 'closed'}
      <p class="msg err">지금은 가입을 받지 않습니다.</p>
    {:else}
      <form onsubmit={submit}>
        {#if mode === 'join'}
          <label class="inp">이름<input bind:value={form.name} required maxlength="50" autocomplete="name" /></label>
        {/if}
        <label class="inp">아이디
          <input bind:value={form.username} required autocomplete="username" autocapitalize="none" spellcheck="false"
            placeholder={mode === 'join' ? '영문·숫자 4~20자' : ''} />
        </label>
        <label class="inp">비밀번호
          <input type="password" bind:value={form.password} required minlength={mode === 'join' ? 8 : undefined}
            autocomplete={mode === 'join' ? 'new-password' : 'current-password'} placeholder={mode === 'join' ? '8자 이상' : ''} />
        </label>
        {#if mode === 'join'}
          <label class="inp">비밀번호 확인<input type="password" bind:value={form.password2} required autocomplete="new-password" /></label>
          <label class="inp">소속 (선택)<input bind:value={form.group_name} maxlength="50" placeholder="예) 열매공동체, 중고등부" /></label>
        {:else}
          <label class="check"><input type="checkbox" bind:checked={form.remember} /> 로그인 유지 (30일)</label>
        {/if}
        {#if error}<p class="msg err" role="alert">{error}</p>{/if}
        <button class="btn block" disabled={busy}>{mode === 'join' ? '가입하기' : '로그인'}</button>
      </form>
    {/if}
    {#if !app.site.raju}
    <p class="alt">
      {#if mode === 'join'}
        이미 계정이 있나요? <a href="#/login{invite}">로그인</a>
      {:else if app.site.join_mode !== 'closed'}
        처음이세요? <a href="#/join{invite}">회원가입</a>
      {/if}
    </p>
    <p class="alt small">비밀번호를 잊으면 관리자에게 초기화를 요청하세요.</p>
    {/if}
  {/if}
  {#if app.site.home_url}
    <p class="homelink"><a class="btn ghost block" href={app.site.home_url}><Icon name="home" size={18} />교회 홈페이지로 가기</a></p>
  {/if}
  <Footer bible={false} />
</main>
