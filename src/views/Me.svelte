<script>
  import { post } from '../lib/api.js';
  import { app, prefs, savePrefs, setUser, logout, toast, refreshGame } from '../lib/state.svelte.js';
  import { go } from '../lib/router.svelte.js';
  import VersionSeg from '../components/VersionSeg.svelte';
  import Buddy from '../components/Buddy.svelte';
  import PushSettings from '../components/PushSettings.svelte';

  let profile = $state({ name: app.user.name, email: app.user.email, group_name: app.user.group_name });
  let pw = $state({ current: '', password: '', password2: '' });

  async function saveProfile(e) {
    e.preventDefault();
    try {
      await setUser((await post('/me/save', profile)).user);
      toast('저장했습니다.');
    } catch (err) { toast(err.message); }
  }
  async function changePassword(e) {
    e.preventDefault();
    if (pw.password !== pw.password2) return toast('새 비밀번호 확인이 다릅니다.');
    try {
      await post('/auth/password', pw);
      pw = { current: '', password: '', password2: '' };
      toast('비밀번호를 바꿨습니다.');
    } catch (err) { toast(err.message); }
  }
  async function pickMode(mode) {
    await savePrefs({ mode });
    refreshGame();
  }
  async function out() {
    try { await logout(); go('#/login'); } catch (err) { toast(err.message); }
  }
</script>

<h1>내 정보</h1>

<section class="card pad">
  <h2>화면 버전</h2>
  <div class="versions-pick">
    <button class:on={prefs().mode !== 'character'} aria-pressed={prefs().mode !== 'character'} onclick={() => pickMode('plain')}>
      <span class="preview"><span class="lines"></span></span>
      <span><b>일반 버전</b><span>차분한 화면</span></span>
    </button>
    <button class:on={prefs().mode === 'character'} aria-pressed={prefs().mode === 'character'} onclick={() => pickMode('character')}>
      <span class="preview"><Buddy mood="point" size={72} /></span>
      <span><b>캐릭터 버전</b><span>통독 길, 열매, 선물</span></span>
    </button>
  </div>
  <p class="muted small gap">언제든 바꿀 수 있어요. 읽음 기록과 열매는 두 버전이 함께 씁니다.</p>
  <label class="check"><input type="checkbox" checked={prefs().public} onchange={(e) => savePrefs({ public: e.target.checked })} />함께 읽는 사람에게 내 진행 상황과 소식 보이기</label>
  <p class="muted small">같은 공동 통독의 참여자 현황에 적용됩니다. 끄면 이름만 보입니다. 관리자는 항상 볼 수 있어요.</p>
  {#if prefs().mode === 'character'}
    <label class="check"><input type="checkbox" checked={prefs().celebrate} onchange={(e) => savePrefs({ celebrate: e.target.checked })} />축하 애니메이션</label>
    <label class="check"><input type="checkbox" checked={prefs().sound} onchange={(e) => savePrefs({ sound: e.target.checked })} />효과음</label>
    <p class="actions"><a href="#/plans">통독표</a><a href="#/progress">내 진도</a><a href="#/notes">묵상 메모</a></p>
  {/if}
</section>

<PushSettings />

<section class="card pad">
  <h2>읽기 설정</h2>
  <p class="label">성경 번역</p>
  <VersionSeg />
  <p class="label">글자 크기</p>
  <div class="seg">
    {#each [[15, '작게'], [17, '보통'], [20, '크게'], [23, '아주 크게']] as [v, l]}
      <button class:on={prefs().font === v} aria-pressed={prefs().font === v} onclick={() => savePrefs({ font: v })}>{l}</button>
    {/each}
  </div>
  {#if prefs().mode !== 'character'}
    <p class="label">화면</p>
    <div class="seg">
      {#each [['system', '기기 설정'], ['light', '밝게'], ['dark', '어둡게']] as [v, l]}
        <button class:on={prefs().theme === v} aria-pressed={prefs().theme === v} onclick={() => savePrefs({ theme: v })}>{l}</button>
      {/each}
    </div>
  {/if}
</section>

<section class="card pad">
  <h2>프로필</h2>
  {#if app.site.raju}
    <p class="muted small">교회 통합 로그인 계정입니다. 이름과 비밀번호는 <a href={app.site.raju.account_url}>내 계정</a>에서 바꿉니다.</p>
  {:else}
    <p class="muted small">아이디 {app.user.username}</p>
  {/if}
  <form onsubmit={saveProfile}>
    <label class="inp">이름<input bind:value={profile.name} required maxlength="50" readonly={!!app.site.raju} /></label>
    <label class="inp">소속<input bind:value={profile.group_name} maxlength="50" placeholder="예) 열매공동체, 중고등부" /></label>
    <label class="inp">이메일 (선택)<input type="email" bind:value={profile.email} maxlength="100" /></label>
    <button class="btn block">저장</button>
  </form>
</section>

{#if !app.site.raju}
<section class="card pad">
  <h2>비밀번호 바꾸기</h2>
  <form onsubmit={changePassword}>
    <label class="inp">현재 비밀번호<input type="password" bind:value={pw.current} required autocomplete="current-password" /></label>
    <label class="inp">새 비밀번호 (8자 이상)<input type="password" bind:value={pw.password} required minlength="8" autocomplete="new-password" /></label>
    <label class="inp">새 비밀번호 확인<input type="password" bind:value={pw.password2} required autocomplete="new-password" /></label>
    <button class="btn ghost block">비밀번호 바꾸기</button>
  </form>
</section>
{/if}

<button class="btn ghost block" onclick={out}>로그아웃</button>
