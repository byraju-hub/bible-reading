<script>
  import { route } from '../lib/router.svelte.js';
  import AdminStats from './admin/Stats.svelte';
  import AdminUsers from './admin/Users.svelte';
  import AdminGroups from './admin/Groups.svelte';
  import AdminPlans from './admin/Plans.svelte';
  import AdminSettings from './admin/Settings.svelte';
  import AdminAwards from './admin/Awards.svelte';

  const MENU = [['', '현황'], ['users', '회원'], ['groups', '공동 통독'], ['plans', '통독표'], ['awards', '시상'], ['settings', '설정']];
  const tab = $derived(route.parts[1] ?? '');
</script>

<h1>관리</h1>
<nav class="subnav" aria-label="관리 메뉴">
  {#each MENU as [key, label]}
    <a href="#/admin{key ? `/${key}` : ''}" aria-current={tab === key ? 'page' : undefined}>{label}</a>
  {/each}
</nav>

{#if tab === 'users'}
  <AdminUsers />
{:else if tab === 'groups'}
  {#key route.parts[2]}<AdminGroups id={Number(route.parts[2] ?? 0)} />{/key}
{:else if tab === 'plans'}
  <AdminPlans />
{:else if tab === 'settings'}
  <AdminSettings />
{:else if tab === 'awards'}
  <AdminAwards />
{:else}
  <AdminStats />
{/if}
