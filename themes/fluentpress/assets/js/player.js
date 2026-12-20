/**
 * FluentPress — 优化版音乐播放器（原生 JS，无框架 / 无 jQuery）
 *
 * 数据契约（主题 PHP 侧，勿改）：
 *   libs/Content.php::parseGlobalPlayer            → .fp_aplayer.player-global[data-*]
 *   libs/content/ScodeParse.php::parseSingleMusic  → .fp_aplayer_music
 *        云解析：data-id / data-server / data-type / data-context
 *        本地：  data-name / data-artist / data-url / data-cover / data-lrc
 *   容器设置：data-order(list|random) / data-preload / data-listMaxHeight
 *   文内 [hplayer] → .fp_aplayer.player-content（同一套子节点契约）
 *   后端：admin-ajax.php?action=hfc_meting_api（插件 HFC_Meting_Action）
 *        song/playlist/album/artist → JSON [{name,artist,url,cover,lrc}]（url/cover/lrc 为代理地址）
 *        type=url/pic → 302 到 CDN；type=lrc → text/plain；server=local → 本地 JSON 歌单
 *   全局注入：window.HF_PLAYER = {api, action, cacheVersion}
 *
 * 跨页面恢复：
 *   保存曲目、进度、音量、静音、循环模式、收起态、面板页签及文内加入的曲目。
 *   新页面以暂停状态恢复曲目与进度，歌单解析完成后对齐索引。读者点击播放后才开始听。
 *
 * 性能：单 Audio 实例复用；事件一次性绑定（document/window 级用 AbortController 统一回收）；
 *      进度用 requestAnimationFrame（暂停 / 页面隐藏 / 收起态不跑）；歌词只在面板可见时计算；
 *      歌单解析 in-flight 去重 + sessionStorage 缓存（2h）；歌词缓存 24h；列表分块渲染。
 */
(function () {
  'use strict';

  var CFG = window.HF_PLAYER;
  if (!CFG || window.HFPlayer) return;

  /* ==================== 常量 ==================== */

  var SVG_NS = 'http://www.w3.org/2000/svg';
  var K_STATE = 'hf-player:state';
  var previousTrack = null;
  var K_LISTS = 'hf-player:lists:v3';
  var K_LRC = 'hf-player:lrc:v2';
  var cacheVersion = String(CFG.cacheVersion || '');
  var STATE_V = 2;
  var LIST_TTL = 2 * 3600 * 1000;      // 与后端列表缓存一致
  var LRC_TTL = 24 * 3600 * 1000;      // 与后端歌词缓存一致
  var SAVE_GAP = 1000;                 // 状态落盘节流
  var CHUNK = 40;                      // 列表分块渲染行数
  var MAX_FAIL = 5;                    // 连续失败上限（防死循环）
  var MAX_EXTRAS = 100;                // 文内加入曲目的持久化上限
  var STATE_BUDGET = 128 * 1024;       // 状态落盘体积预算（超出先裁剪附加曲目）
  var TAB_ID = Math.random().toString(36).slice(2, 8);
  var LIST_BUDGET = 1200000;           // sessionStorage 歌单缓存字节预算
  var LRC_BUDGET = 400000;
  var MODES = ['list', 'single', 'shuffle'];
  var MODE_TEXT = { list: '列表循环', single: '单曲循环', shuffle: '随机播放' };
  var SERVER_TEXT = { netease: '网易云', tencent: 'QQ音乐', local: '本地' };

  /* 图标兜底：PHP sprite 只输出本请求 hf_icon() 用到的图标，
     播放器用到但未被 PHP 输出的，这里用官方 Fluent 图标路径补一个 symbol。
     路径取自主题 assets/icons/*.svg（fluentui-system-icons，MIT）。 */
  var ICON_PATHS = {
    "play": "M7.60846 4.61489C7.1087 4.34296 6.5 4.70472 6.5 5.27368V18.726C6.5 19.2949 7.1087 19.6567 7.60846 19.3848L19.97 12.6586C20.4921 12.3746 20.4921 11.6251 19.97 11.341L7.60846 4.61489ZM5 5.27368C5 3.56682 6.82609 2.48151 8.32538 3.2973L20.687 10.0235C22.2531 10.8756 22.2531 13.124 20.687 13.9762L8.32538 20.7024C6.82609 21.5181 5 20.4328 5 18.726V5.27368Z",
    "pause": "M6.25 3C5.00736 3 4 4.00736 4 5.25V18.75C4 19.9926 5.00736 21 6.25 21H8.75C9.99264 21 11 19.9926 11 18.75V5.25C11 4.00736 9.99264 3 8.75 3H6.25ZM5.5 5.25C5.5 4.83579 5.83579 4.5 6.25 4.5H8.75C9.16421 4.5 9.5 4.83579 9.5 5.25V18.75C9.5 19.1642 9.16421 19.5 8.75 19.5H6.25C5.83579 19.5 5.5 19.1642 5.5 18.75V5.25ZM15.25 3C14.0074 3 13 4.00736 13 5.25V18.75C13 19.9926 14.0074 21 15.25 21H17.75C18.9926 21 20 19.9926 20 18.75V5.25C20 4.00736 18.9926 3 17.75 3H15.25ZM14.5 5.25C14.5 4.83579 14.8358 4.5 15.25 4.5H17.75C18.1642 4.5 18.5 4.83579 18.5 5.25V18.75C18.5 19.1642 18.1642 19.5 17.75 19.5H15.25C14.8358 19.5 14.5 19.1642 14.5 18.75V5.25Z",
    "prev": "M20.9999 4.753C20.9999 3.34519 19.4221 2.51363 18.2607 3.30937L7.76228 10.5028C6.7521 11.1949 6.74691 12.6839 7.75223 13.3831L18.2507 20.6847C19.411 21.4917 20.9999 20.6613 20.9999 19.248V4.753ZM19.1086 4.54677C19.2745 4.43309 19.4999 4.55189 19.4999 4.753V19.248C19.4999 19.4499 19.2729 19.5685 19.1072 19.4532L8.60869 12.1517C8.46507 12.0518 8.46581 11.8391 8.61013 11.7402L19.1086 4.54677ZM3 3.75C3 3.33579 3.33579 3 3.75 3C4.16421 3 4.5 3.33579 4.5 3.75V20.25C4.5 20.6642 4.16421 21 3.75 21C3.33579 21 3 20.6642 3 20.25V3.75Z",
    "next": "M3.00012 4.753C3.00012 3.34519 4.57793 2.51363 5.73928 3.30937L16.2377 10.5028C17.2479 11.1949 17.2531 12.6839 16.2478 13.3831L5.74932 20.6847C4.58899 21.4917 3.00012 20.6613 3.00012 19.248V4.753ZM4.89143 4.54677C4.72552 4.43309 4.50012 4.55189 4.50012 4.753V19.248C4.50012 19.4499 4.72711 19.5685 4.89287 19.4532L15.3913 12.1517C15.5349 12.0518 15.5342 11.8391 15.3899 11.7402L4.89143 4.54677ZM21 3.75C21 3.33579 20.6642 3 20.25 3C19.8358 3 19.5 3.33579 19.5 3.75V20.25C19.5 20.6642 19.8358 21 20.25 21C20.6642 21 21 20.6642 21 20.25V3.75Z",
    "playlist": "M7.75 9.25C8.30228 9.25 8.75 8.80228 8.75 8.25C8.75 7.69772 8.30228 7.25 7.75 7.25C7.19772 7.25 6.75 7.69772 6.75 8.25C6.75 8.80228 7.19772 9.25 7.75 9.25ZM11.25 7.5C10.8358 7.5 10.5 7.83579 10.5 8.25C10.5 8.66421 10.8358 9 11.25 9H16.75C17.1642 9 17.5 8.66421 17.5 8.25C17.5 7.83579 17.1642 7.5 16.75 7.5H11.25ZM11.2501 11.25C10.8358 11.25 10.5001 11.5858 10.5001 12C10.5001 12.4142 10.8358 12.75 11.2501 12.75H16.7499C17.1642 12.75 17.4999 12.4142 17.4999 12C17.4999 11.5858 17.1642 11.25 16.7499 11.25H11.2501ZM10.5001 15.75C10.5001 15.3358 10.8358 15 11.2501 15H16.7499C17.1642 15 17.4999 15.3358 17.4999 15.75C17.4999 16.1642 17.1642 16.5 16.7499 16.5H11.2501C10.8358 16.5 10.5001 16.1642 10.5001 15.75ZM8.75 12C8.75 12.5523 8.30228 13 7.75 13C7.19772 13 6.75 12.5523 6.75 12C6.75 11.4477 7.19772 11 7.75 11C8.30228 11 8.75 11.4477 8.75 12ZM7.75 16.75C8.30228 16.75 8.75 16.3023 8.75 15.75C8.75 15.1977 8.30228 14.75 7.75 14.75C7.19772 14.75 6.75 15.1977 6.75 15.75C6.75 16.3023 7.19772 16.75 7.75 16.75ZM6.25 3C4.45507 3 3 4.45507 3 6.25V17.75C3 19.5449 4.45507 21 6.25 21H17.75C19.5449 21 21 19.5449 21 17.75V6.25C21 4.45507 19.5449 3 17.75 3H6.25ZM4.5 6.25C4.5 5.2835 5.2835 4.5 6.25 4.5H17.75C18.7165 4.5 19.5 5.2835 19.5 6.25V17.75C19.5 18.7165 18.7165 19.5 17.75 19.5H6.25C5.2835 19.5 4.5 18.7165 4.5 17.75V6.25Z",
    "volume": "M15 4.24951C15 3.17089 13.7255 2.59866 12.9195 3.31534L8.42794 7.30861C8.29065 7.43067 8.11333 7.4981 7.92961 7.4981H4.25C3.00736 7.4981 2 8.50546 2 9.7481V14.246C2 15.4886 3.00736 16.496 4.25 16.496H7.92956C8.11329 16.496 8.29063 16.5634 8.42793 16.6855L12.9194 20.6792C13.7255 21.396 15 20.8238 15 19.7451V4.24951ZM9.4246 8.42962L13.5 4.8063V19.1883L9.42465 15.5646C9.01275 15.1983 8.48074 14.996 7.92956 14.996H4.25C3.83579 14.996 3.5 14.6602 3.5 14.246V9.7481C3.5 9.33388 3.83579 8.9981 4.25 8.9981H7.92961C8.48075 8.9981 9.01272 8.79581 9.4246 8.42962ZM18.9916 5.89684C19.3244 5.6503 19.7941 5.72028 20.0407 6.05313C21.2717 7.71521 22 9.77341 22 11.9995C22 14.2256 21.2717 16.2838 20.0407 17.9459C19.7941 18.2788 19.3244 18.3488 18.9916 18.1022C18.6587 17.8557 18.5888 17.386 18.8353 17.0531C19.8815 15.6406 20.5 13.8934 20.5 11.9995C20.5 10.1057 19.8815 8.35848 18.8353 6.94592C18.5888 6.61307 18.6587 6.14338 18.9916 5.89684ZM17.143 8.36884C17.5072 8.17165 17.9624 8.30709 18.1596 8.67135C18.6958 9.66196 19 10.7963 19 11.9995C19 13.2027 18.6958 14.3371 18.1596 15.3277C17.9624 15.6919 17.5072 15.8274 17.143 15.6302C16.7787 15.433 16.6432 14.9778 16.8404 14.6136C17.2609 13.8368 17.5 12.9472 17.5 11.9995C17.5 11.0518 17.2609 10.1622 16.8404 9.38544C16.6432 9.02118 16.7787 8.56603 17.143 8.36884Z",
    "volume-mute": "M12.9195 3.31534C13.7255 2.59866 15 3.17089 15 4.24951V19.7451C15 20.8238 13.7255 21.396 12.9194 20.6792L8.42793 16.6855C8.29063 16.5634 8.11329 16.496 7.92956 16.496H4.25C3.00736 16.496 2 15.4886 2 14.246V9.7481C2 8.50546 3.00736 7.4981 4.25 7.4981H7.92961C8.11333 7.4981 8.29065 7.43067 8.42794 7.30861L12.9195 3.31534ZM13.5 4.8063L9.4246 8.42962C9.01272 8.79581 8.48075 8.9981 7.92961 8.9981H4.25C3.83579 8.9981 3.5 9.33388 3.5 9.7481V14.246C3.5 14.6602 3.83579 14.996 4.25 14.996H7.92956C8.48074 14.996 9.01275 15.1983 9.42465 15.5646L13.5 19.1883V4.8063ZM16.2197 9.2192C16.5126 8.9263 16.9874 8.9263 17.2803 9.2192L19 10.9389L20.7197 9.2192C21.0126 8.9263 21.4874 8.9263 21.7803 9.2192C22.0732 9.51209 22.0732 9.98696 21.7803 10.2799L20.0607 11.9995L21.7803 13.7192C22.0732 14.0121 22.0732 14.487 21.7803 14.7799C21.4874 15.0728 21.0126 15.0728 20.7197 14.7799L19 13.0602L17.2803 14.7799C16.9874 15.0728 16.5126 15.0728 16.2197 14.7799C15.9268 14.487 15.9268 14.0121 16.2197 13.7192L17.9393 11.9995L16.2197 10.2799C15.9268 9.98696 15.9268 9.51209 16.2197 9.2192Z",
    "loop": "M14.6102 2.47047L14.5334 2.4031C14.2394 2.17855 13.818 2.20101 13.5495 2.47047L13.4824 2.54755C13.2587 2.84259 13.281 3.26552 13.5495 3.53498L15.521 5.5118H8.5L8.26687 5.51592C4.785 5.63911 2 8.51085 2 12.0354C2 13.7259 2.6407 15.2663 3.6917 16.4252L3.76407 16.4947C3.89496 16.6065 4.06463 16.674 4.25 16.674C4.66421 16.674 5 16.337 5 15.9213C5 15.7481 4.9417 15.5885 4.84373 15.4613L4.64439 15.2306C3.92953 14.3627 3.5 13.2494 3.5 12.0354C3.5 9.26396 5.73858 7.01725 8.5 7.01725H15.381L13.5495 8.85754L13.4824 8.93463C13.2587 9.22967 13.281 9.6526 13.5495 9.92206C13.8424 10.216 14.3173 10.216 14.6102 9.92206L17.7922 6.72852L17.8593 6.65144C18.083 6.3564 18.0606 5.93347 17.7922 5.66401L14.6102 2.47047ZM20.23 7.57108C20.0999 7.46224 19.9326 7.39677 19.75 7.39677C19.3358 7.39677 19 7.73378 19 8.14949C19 8.33618 19.0677 8.507 19.1791 8.63722C19.9992 9.53109 20.5 10.7246 20.5 12.0354C20.5 14.8069 18.2614 17.0536 15.5 17.0536H8.558L10.4634 15.1425L10.5365 15.0573C10.7339 14.7897 10.7319 14.4206 10.5305 14.155L10.4634 14.0779L10.3785 14.0045C10.1119 13.8065 9.74409 13.8085 9.47951 14.0106L9.40271 14.0779L6.22073 17.2715L6.14756 17.3566C5.95023 17.6242 5.95224 17.9934 6.15361 18.2589L6.22073 18.336L9.40271 21.5295L9.48683 21.6024C9.78044 21.8211 10.1971 21.7968 10.4634 21.5295C10.7319 21.2601 10.7542 20.8371 10.5305 20.5421L10.4634 20.465L8.564 18.559H15.5L15.7331 18.5549C19.215 18.4317 22 15.56 22 12.0354C22 10.342 21.3571 8.79923 20.3029 7.63965L20.23 7.57108Z",
    "shuffle": "M19.2803 4.71967C18.9874 4.42678 18.5126 4.42678 18.2197 4.71967C17.9268 5.01256 17.9268 5.48744 18.2197 5.78033L19.4393 6.99999H19.25C15.332 6.99999 12.8269 9.30232 10.5579 11.3877L10.4925 11.4477C8.15388 13.5968 6.04432 15.5 2.75 15.5C2.33579 15.5 2 15.8358 2 16.25C2 16.6642 2.33579 17 2.75 17C6.66803 17 9.1731 14.6977 11.4421 12.6123L11.4421 12.6123L11.5075 12.5522C13.8461 10.4032 15.9557 8.49999 19.25 8.49999H19.4393L18.2197 9.71966C17.9268 10.0126 17.9268 10.4874 18.2197 10.7803C18.5126 11.0732 18.9874 11.0732 19.2803 10.7803L21.7803 8.28032C21.921 8.13967 22 7.9489 22 7.74999C22 7.55108 21.921 7.36031 21.7803 7.21966L19.2803 4.71967ZM2.75 6.99983C5.99799 6.99983 8.27497 8.58203 10.2514 10.3112C10.1492 10.4048 10.0482 10.4978 9.94821 10.5897L9.81591 10.7113C9.58463 10.9239 9.35843 11.1309 9.13588 11.3316C7.28326 9.73131 5.39993 8.49983 2.75 8.49983C2.33579 8.49983 2 8.16405 2 7.74983C2 7.33562 2.33579 6.99983 2.75 6.99983ZM19.25 16.9998C16.0021 16.9998 13.7251 15.4177 11.7487 13.6885C11.8507 13.5951 11.9515 13.5023 12.0513 13.4105L12.0518 13.4101L12.1841 13.2885C12.4154 13.0759 12.6416 12.8688 12.8642 12.6681C14.7168 14.2684 16.6001 15.4998 19.25 15.4998H19.4393L18.2197 14.2802C17.9268 13.9873 17.9268 13.5124 18.2197 13.2195C18.5126 12.9266 18.9874 12.9266 19.2803 13.2195L21.7803 15.7195C21.921 15.8602 22 16.0509 22 16.2498C22 16.4487 21.921 16.6395 21.7803 16.7802L19.2803 19.2802C18.9874 19.5731 18.5126 19.5731 18.2197 19.2802C17.9268 18.9873 17.9268 18.5124 18.2197 18.2195L19.4393 16.9998H19.25Z",
    "music": "M19.6977 2.14829C19.8879 2.28981 20 2.51293 20 2.75001V16.25C20 16.2767 19.9986 16.303 19.9959 16.329C19.9986 16.3856 20 16.4427 20 16.5C20 18.433 18.433 20 16.5 20C14.567 20 13 18.433 13 16.5C13 14.567 14.567 13 16.5 13C17.2436 13 17.9331 13.2319 18.5 13.6273V7.75803L10 10.308V18.25C10 18.2766 9.99861 18.303 9.99589 18.3289C9.99862 18.3856 10 18.4426 10 18.5C10 20.433 8.433 22 6.5 22C4.567 22 3 20.433 3 18.5C3 16.567 4.567 15 6.5 15C7.24362 15 7.93308 15.2319 8.5 15.6273V5.75001C8.5 5.4188 8.71725 5.12681 9.03449 5.03164L19.0345 2.03164C19.2616 1.96351 19.5075 2.00677 19.6977 2.14829ZM10 8.74198L18.5 6.19198V3.75803L10 6.30803V8.74198ZM6.5 16.5C5.39543 16.5 4.5 17.3954 4.5 18.5C4.5 19.6046 5.39543 20.5 6.5 20.5C7.60457 20.5 8.5 19.6046 8.5 18.5C8.5 17.3954 7.60457 16.5 6.5 16.5ZM14.5 16.5C14.5 17.6046 15.3954 18.5 16.5 18.5C17.6046 18.5 18.5 17.6046 18.5 16.5C18.5 15.3954 17.6046 14.5 16.5 14.5C15.3954 14.5 14.5 15.3954 14.5 16.5Z",
    "minimize": "M8.5 3.75C8.5 3.33579 8.16421 3 7.75 3C7.33579 3 7 3.33579 7 3.75V6.25C7 6.66421 6.66421 7 6.25 7H3.75C3.33579 7 3 7.33579 3 7.75C3 8.16421 3.33579 8.5 3.75 8.5H6.25C7.49264 8.5 8.5 7.49264 8.5 6.25V3.75ZM8.5 20.25C8.5 20.6642 8.16421 21 7.75 21C7.33579 21 7 20.6642 7 20.25V17.75C7 17.3358 6.66421 17 6.25 17H3.75C3.33579 17 3 16.6642 3 16.25C3 15.8358 3.33579 15.5 3.75 15.5H6.25C7.49264 15.5 8.5 16.5074 8.5 17.75V20.25ZM16.25 3C15.8358 3 15.5 3.33579 15.5 3.75V6.25C15.5 7.49264 16.5074 8.5 17.75 8.5H20.25C20.6642 8.5 21 8.16421 21 7.75C21 7.33579 20.6642 7 20.25 7H17.75C17.3358 7 17 6.66421 17 6.25V3.75C17 3.33579 16.6642 3 16.25 3ZM15.5 20.25C15.5 20.6642 15.8358 21 16.25 21C16.6642 21 17 20.6642 17 20.25V17.75C17 17.3358 17.3358 17 17.75 17H20.25C20.6642 17 21 16.6642 21 16.25C21 15.8358 20.6642 15.5 20.25 15.5H17.75C16.5074 15.5 15.5 16.5074 15.5 17.75V20.25Z",
    "close": "M4.39705 4.55379L4.46967 4.46967C4.73594 4.2034 5.1526 4.1792 5.44621 4.39705L5.53033 4.46967L12 10.939L18.4697 4.46967C18.7626 4.17678 19.2374 4.17678 19.5303 4.46967C19.8232 4.76256 19.8232 5.23744 19.5303 5.53033L13.061 12L19.5303 18.4697C19.7966 18.7359 19.8208 19.1526 19.6029 19.4462L19.5303 19.5303C19.2641 19.7966 18.8474 19.8208 18.5538 19.6029L18.4697 19.5303L12 13.061L5.53033 19.5303C5.23744 19.8232 4.76256 19.8232 4.46967 19.5303C4.17678 19.2374 4.17678 18.7626 4.46967 18.4697L10.939 12L4.46967 5.53033C4.2034 5.26406 4.1792 4.8474 4.39705 4.55379L4.46967 4.46967L4.39705 4.55379Z"
  };

  var doc = document;
  var root = doc.documentElement;
  var motionQuery = window.matchMedia ? window.matchMedia('(prefers-reduced-motion: reduce)') : null;
  var abort = typeof AbortController === 'function' ? new AbortController() : null;
  var SIG = abort ? { signal: abort.signal } : undefined;

  /* ==================== 运行态 ==================== */

  var audio = null;
  var ui = {};
  var wrap = null;
  var list = [];
  var extras = [];
  var index = -1;
  var current = null;
  var mode = 'list';
  var volume = 0.8;
  var muted = false;
  var mini = true;
  var panelOpen = false;
  var tab = 'list';
  var intent = false;          // 本页是否有读者启动的播放会话
  var failStreak = 0;
  var loadSeq = 0;        // 每次换源 +1
  var failHandled = 0;    // 已处理失败的换源序号（error 事件与 play() 拒绝可能同时到达）
  var failed = Object.create(null);
  var history = [];
  var seeking = false;
  var seekTarget = 0;
  var rafId = 0;
  var lastSave = 0;
  var lastSec = -1;
  var lastFill = -1;
  var listDirty = true;
  var listRendered = 0;
  var listObserver = null;
  var toastTimer = 0;
  var sources = [];
  var settings = { order: 'list', preload: 'metadata', listHeight: 260 };
  var lrcKey = '';
  var lrcTimes = [];
  var lrcIndex = -1;
  var lrcHold = 0;
  var visible = false;
  var foreign = { ts: 0, playing: false };   // 其它标签页最近一次落盘（多标签页互让）

  var memLists = new Map();
  var inflight = new Map();
  var lrcFlight = new Map();
  var ssLists = null;
  var ssLrc = null;
  var spriteHost = null;

  /* ==================== 小工具 ==================== */

  function el(tag, cls, text) {
    var n = doc.createElement(tag);
    if (cls) n.className = cls;
    if (text != null) n.textContent = text;
    return n;
  }

  function clamp(v, a, b) { return v < a ? a : (v > b ? b : v); }

  /** 目标时间是否落在可 seek 区间：不可 seek 的流不要写 currentTime（会被浏览器打回 0） */
  function canSeek(t) {
    if (!audio || !isFinite(audio.duration) || audio.duration <= 0) return false;
    var s = audio.seekable;
    if (!s || !s.length) return false;
    for (var i = 0; i < s.length; i++) {
      if (t >= s.start(i) - 0.25 && t <= s.end(i) + 0.25) return true;
    }
    return false;
  }

  function seekTo(t) {
    if (!canSeek(t)) return false;
    try { audio.currentTime = clamp(t, 0, audio.duration); } catch (e) { return false; }
    return true;
  }

  function fmtTime(s) {
    if (!isFinite(s) || s < 0) s = 0;
    s = Math.floor(s);
    var m = Math.floor(s / 60), r = s % 60;
    return m + ':' + (r < 10 ? '0' : '') + r;
  }

  function hash(str) {
    var h = 5381, i = str.length;
    while (i) h = (h * 33) ^ str.charCodeAt(--i);
    return (h >>> 0).toString(36);
  }

  function reduced() {
    return document.documentElement.dataset.hfMotion === 'off' || !!(motionQuery && motionQuery.matches);
  }

  function lsRead(key) {
    try { return window.localStorage.getItem(key); } catch (e) { return null; }
  }

  function lsWrite(key, val) {
    try { window.localStorage.setItem(key, val); return true; } catch (e) { return false; }
  }

  function ssBag(key) {
    var mem = key === K_LISTS ? ssLists : ssLrc;
    if (mem) return mem;
    var raw = null;
    try { raw = window.sessionStorage.getItem(key); } catch (e) { raw = null; }
    var entry = null;
    try { entry = raw ? JSON.parse(raw) : null; } catch (e) { /* cache miss */ }
    var bag = entry && entry.version === cacheVersion && entry.items && typeof entry.items === 'object'
      ? entry.items : {};
    if (key === K_LISTS) ssLists = bag; else ssLrc = bag;
    return bag;
  }

  /** 写 sessionStorage：超预算时按时间淘汰最旧条目，仍超则放弃（不影响播放） */
  function ssFlush(key, budget) {
    var bag = ssBag(key);
    var text;
    try { text = JSON.stringify({ version: cacheVersion, items: bag }); } catch (e) { return; }
    if (text.length > budget) {
      var keys = Object.keys(bag).sort(function (a, b) { return (bag[a].ts || 0) - (bag[b].ts || 0); });
      while (keys.length > 1 && text.length > budget) {
        delete bag[keys.shift()];
        try { text = JSON.stringify({ version: cacheVersion, items: bag }); } catch (e) { return; }
      }
      if (text.length > budget) return;
    }
    try { window.sessionStorage.setItem(key, text); } catch (e) { /* 配额 */ }
  }

  /* ==================== 图标 ==================== */

  function ensureSymbol(name) {
    if (doc.getElementById('hf-i-' + name)) return;
    var d = ICON_PATHS[name];
    if (!d) return;
    if (!spriteHost) {
      spriteHost = doc.createElementNS(SVG_NS, 'svg');
      spriteHost.setAttribute('class', 'hf-icon-sprite');
      spriteHost.setAttribute('aria-hidden', 'true');
      spriteHost.setAttribute('focusable', 'false');
      spriteHost.setAttribute('width', '0');
      spriteHost.setAttribute('height', '0');
      doc.body.appendChild(spriteHost);
    }
    var sym = doc.createElementNS(SVG_NS, 'symbol');
    sym.setAttribute('id', 'hf-i-' + name);
    sym.setAttribute('viewBox', '0 0 24 24');
    var path = doc.createElementNS(SVG_NS, 'path');
    path.setAttribute('d', d);
    path.setAttribute('fill', 'currentColor');
    sym.appendChild(path);
    spriteHost.appendChild(sym);
  }

  function iconSvg(name) {
    ensureSymbol(name);
    var svg = doc.createElementNS(SVG_NS, 'svg');
    svg.setAttribute('class', 'hf-icon');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('aria-hidden', 'true');
    svg.setAttribute('focusable', 'false');
    var use = doc.createElementNS(SVG_NS, 'use');
    use.setAttribute('href', '#hf-i-' + name);
    svg.appendChild(use);
    return svg;
  }

  /** 换图标只改 use@href，不重建节点 */
  function swapIcon(btn, name, label) {
    ensureSymbol(name);
    var use = btn.querySelector('use');
    if (use) use.setAttribute('href', '#hf-i-' + name);
    if (label) { btn.setAttribute('aria-label', label); btn.title = label; }
  }

  function iconMarkup(name) {
    return '<svg class="hf-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><use href="#hf-i-' + name + '"></use></svg>';
  }

  /* ==================== 数据源 ==================== */

  function readDescriptors(scope) {
    var out = [];
    if (!scope) return out;
    var nodes = scope.querySelectorAll('.fp_aplayer_music');
    for (var i = 0; i < nodes.length; i++) {
      var d = nodes[i].dataset;
      if (d.id) {
        out.push({ kind: 'cloud', server: d.server || 'netease', type: d.type || 'playlist', id: d.id, context: d.context || '0' });
      } else if (d.url) {
        out.push({
          kind: 'local', name: d.name || d.title || '未知曲目', artist: d.artist || d.author || '',
          url: d.url, cover: d.cover || d.pic || '', lrc: d.lrc || ''
        });
      }
    }
    return out;
  }

  function readSettings(node) {
    var s = { order: 'list', preload: 'metadata', listHeight: 260 };
    if (!node) return s;
    var d = node.dataset;
    if (d.order === 'random') s.order = 'random';
    if (d.preload === 'false' || d.preload === 'none') s.preload = 'none';
    var h = parseInt(d.listmaxheight || d.listMaxHeight || '', 10);
    if (isFinite(h) && h > 0) s.listHeight = clamp(h, 160, 420);
    return s;
  }

  function proxyKey(url) {
    try {
      var u = new URL(url, window.location.href);
      var id = u.searchParams.get('id');
      var type = u.searchParams.get('type');
      if (id && (type === 'url' || !type)) return (u.searchParams.get('server') || 'x') + ':' + id;
    } catch (e) { /* 非法 URL */ }
    return '';
  }

  function isLegacyProxyTrack(track) {
    if (!track || !track.url) return false;
    try {
      var endpoint = new URL(CFG.api, window.location.href);
      var url = new URL(track.url, window.location.href);
      return url.origin === endpoint.origin && url.pathname === endpoint.pathname
        && url.searchParams.get('action') === CFG.action && !url.searchParams.has('parent_id');
    } catch (e) {
      return false;
    }
  }

  function makeTrack(o) {
    if (!o || !o.url) return null;
    var url = String(o.url);
    return {
      key: proxyKey(url) || ('u:' + hash(url)),
      name: String(o.name || o.title || '未知曲目'),
      artist: String(o.artist || o.author || ''),
      url: url,
      cover: String(o.cover || o.pic || ''),
      lrc: String(o.lrc || '')
    };
  }

  function listCacheRead(key) {
    var e = ssBag(K_LISTS)[key];
    if (e && Array.isArray(e.t) && (Date.now() - (e.ts || 0)) < LIST_TTL) return e.t;
    return null;
  }

  function listCacheWrite(key, tracks) {
    if (!tracks.length) return;   // 失败不落前端缓存（后端已做短 TTL 失败缓存）
    ssBag(K_LISTS)[key] = { ts: Date.now(), t: tracks };
    ssFlush(K_LISTS, LIST_BUDGET);
  }

  /** 单个来源解析：内存 → sessionStorage → 网络，in-flight 去重 */
  function resolveDesc(desc) {
    if (desc.kind === 'local') {
      var t = makeTrack(desc);
      return Promise.resolve(t ? [t] : []);
    }
    var key = desc.context + ':' + desc.server + ':' + desc.type + ':' + desc.id;
    if (memLists.has(key)) return Promise.resolve(memLists.get(key));
    if (inflight.has(key)) return inflight.get(key);
    var cached = listCacheRead(key);
    if (cached) { memLists.set(key, cached); return Promise.resolve(cached); }

    var url = CFG.api + '?action=' + encodeURIComponent(CFG.action)
      + '&server=' + encodeURIComponent(desc.server)
      + '&type=' + encodeURIComponent(desc.type)
      + '&id=' + encodeURIComponent(desc.id)
      + '&context=' + encodeURIComponent(desc.context || '0');

    var p = fetch(url, { credentials: 'same-origin' })
      .then(function (r) { return r.ok ? r.json() : []; })
      .then(function (arr) {
        var tracks = [];
        if (Array.isArray(arr)) {
          for (var i = 0; i < arr.length; i++) {
            var t = makeTrack(arr[i]);
            if (t) tracks.push(t);
          }
        }
        memLists.set(key, tracks);
        listCacheWrite(key, tracks);
        return tracks;
      })
      .catch(function () { return []; })
      .then(function (tracks) { inflight.delete(key); return tracks; });

    inflight.set(key, p);
    return p;
  }

  function resolveDescs(descs) {
    return Promise.all(descs.map(resolveDesc)).then(function (groups) {
      var out = [], seen = Object.create(null);
      groups.forEach(function (g) {
        g.forEach(function (t) {
          if (!seen[t.key]) { seen[t.key] = 1; out.push(t); }
        });
      });
      return out;
    });
  }

  /* ==================== 状态持久化 ==================== */

  function readState() {
    var raw = lsRead(K_STATE);
    if (!raw) return null;
    var s = null;
    try { s = JSON.parse(raw); } catch (e) { return null; }
    if (!s || s.v !== STATE_V) return null;
    // data: URI 不是合法生产音源（只可能来自调试注入）。
    // localStorage 按源共享，任一标签页写入的调试曲目会被其它标签页续播，
    // 这里在恢复入口丢弃，避免调试残留跨标签页扩散。
    if (s.track && typeof s.track.url === 'string' && s.track.url.indexOf('data:') === 0) {
      s.track = null;
      s.key = '';
      s.time = 0;
      s.playing = false;
    }
    if (Array.isArray(s.extras)) {
      s.extras = s.extras.filter(function (t) {
        return t && typeof t.url === 'string' && t.url.indexOf('data:') !== 0;
      });
    }
    return s;
  }

  function saveState(force) {
    if (previousTrack && !current) return;
    var now = Date.now();
    if (!force && now - lastSave < SAVE_GAP) return;
    // 后台标签页不做周期落盘，避免盖掉前台标签页的进度
    if (!force && doc.hidden) return;
    // 另一个标签页正在播放且仍在活跃落盘（5s 内）→ 由它持有状态，本页暂停态不抢
    var playingNow = intent && audio && !audio.paused;
    if (foreign.playing && foreign.ts > lastSave && (now - foreign.ts) < 5000 && !playingNow) return;
    lastSave = now;
    var payload = {
      v: STATE_V, cacheVersion: cacheVersion, ts: now, tab: TAB_ID, mode: mode, vol: volume, muted: muted,
      layout: mini ? 'mini' : 'bar', tabView: tab, playing: intent,
      time: audio ? (seekTarget || audio.currentTime || 0) : 0,
      key: current ? current.key : '',
      track: current ? { name: current.name, artist: current.artist, url: current.url, cover: current.cover, lrc: current.lrc, key: current.key } : null,
      extras: extras.slice(0, MAX_EXTRAS)
    };
    var text = JSON.stringify(payload);
    // 体积兜底：先丢掉超长（data: 之类）的附加曲目，再清空附加曲目，最后退化为最小状态
    if (text.length > STATE_BUDGET) {
      payload.extras = payload.extras.filter(function (t) { return t.url.length <= 1024; });
      text = JSON.stringify(payload);
    }
    if (text.length > STATE_BUDGET) {
      payload.extras = [];
      text = JSON.stringify(payload);
    }
    if (!lsWrite(K_STATE, text)) {
      payload.extras = [];
      if (payload.track && payload.track.url.length > 2048) payload.track = null;
      lsWrite(K_STATE, JSON.stringify(payload));
    }
  }

  /* ==================== UI 构建 ==================== */

  function buildUI() {
    wrap = el('div', 'hf-player');
    wrap.id = 'hf-player';
    wrap.dataset.state = mini ? 'mini' : 'bar';
    wrap.hidden = true;
    wrap.innerHTML =
      '<div class="hf-player__toast" role="status" aria-live="polite"></div>'
      + '<div class="hf-player__panel hf-acrylic" id="hf-player-panel" role="region" aria-label="播放器面板" aria-hidden="true" inert>'
      + '<div class="hf-player__panel-head">'
      + '<div class="hf-player__tabs" role="tablist" aria-label="播放器视图">'
      + '<button type="button" class="hf-player__tab" role="tab" id="hf-player-tab-list" aria-controls="hf-player-pane-list" aria-selected="true">播放列表</button>'
      + '<button type="button" class="hf-player__tab" role="tab" id="hf-player-tab-lrc" aria-controls="hf-player-pane-lrc" aria-selected="false">歌词</button>'
      + '</div>'
      + '<span class="hf-player__count"></span>'
      + '<button type="button" class="hf-btn hf-btn--subtle hf-btn--icon hf-player__close" aria-label="关闭面板" title="关闭面板">' + iconMarkup('close') + '</button>'
      + '</div>'
      + '<div class="hf-player__pane" id="hf-player-pane-list" role="tabpanel" aria-labelledby="hf-player-tab-list"><ul class="hf-player__list"></ul></div>'
      + '<div class="hf-player__pane" id="hf-player-pane-lrc" role="tabpanel" aria-labelledby="hf-player-tab-lrc" hidden><div class="hf-player__lrc"></div></div>'
      + '</div>'
      + '<div class="hf-player__bar hf-acrylic">'
      + '<button type="button" class="hf-player__cover-btn" aria-label="展开播放列表与歌词" title="展开播放列表与歌词">'
      + '<img class="hf-player__cover" alt="" decoding="async" hidden>'
      + '<span class="hf-player__cover-ph">' + iconMarkup('music') + '</span>'
      + '</button>'
      + '<div class="hf-player__meta"><span class="hf-player__title">未在播放</span><span class="hf-player__artist"></span></div>'
      + '<div class="hf-player__controls">'
      + '<button type="button" class="hf-btn hf-btn--subtle hf-btn--icon hf-player__prev" aria-label="上一首" title="上一首">' + iconMarkup('prev') + '</button>'
      + '<button type="button" class="hf-btn hf-btn--accent hf-btn--icon hf-player__play" aria-label="播放" title="播放">' + iconMarkup('play') + '</button>'
      + '<button type="button" class="hf-btn hf-btn--subtle hf-btn--icon hf-player__next" aria-label="下一首" title="下一首">' + iconMarkup('next') + '</button>'
      + '<button type="button" class="hf-btn hf-btn--subtle hf-btn--icon hf-player__mode" aria-label="循环模式：列表循环" title="循环模式：列表循环">'
      + iconMarkup('loop') + '<span class="hf-player__mode-badge" hidden>1</span></button>'
      + '</div>'
      + '<div class="hf-player__time">'
      + '<span class="hf-player__cur">0:00</span>'
      + '<input type="range" class="hf-slider hf-player__seek" min="0" max="1000" step="1" value="0" aria-label="播放进度" aria-valuetext="0:00 / 0:00">'
      + '<span class="hf-player__dur">0:00</span>'
      + '</div>'
      + '<span class="hf-player__spin" hidden aria-hidden="true"></span>'
      + '<button type="button" class="hf-btn hf-btn--accent hf-player__resume" hidden>继续播放</button>'
      + '<div class="hf-player__extra">'
      + '<div class="hf-player__vol-wrap">'
      + '<button type="button" class="hf-btn hf-btn--subtle hf-btn--icon hf-player__mute" aria-label="静音" title="静音">' + iconMarkup('volume') + '</button>'
      + '<input type="range" class="hf-slider hf-player__vol" min="0" max="100" step="1" value="80" aria-label="音量">'
      + '</div>'
      + '<button type="button" class="hf-btn hf-btn--subtle hf-btn--icon hf-player__list-toggle" aria-label="播放列表" title="播放列表" aria-expanded="false" aria-controls="hf-player-panel">' + iconMarkup('playlist') + '</button>'
      + '<button type="button" class="hf-btn hf-btn--subtle hf-btn--icon hf-player__collapse" aria-label="收起播放器" title="收起播放器">' + iconMarkup('minimize') + '</button>'
      + '</div>'
      + '</div>'
      + '<div class="hf-player__mini">'
      + '<button type="button" class="hf-player__mini-cover" aria-label="展开播放器" title="展开播放器">'
      + '<img class="hf-player__cover" alt="" decoding="async" hidden>'
      + '<span class="hf-player__cover-ph">' + iconMarkup('music') + '</span>'
      + '</button>'
      + '<button type="button" class="hf-btn hf-btn--accent hf-btn--icon hf-player__mini-toggle" aria-label="播放" title="播放">' + iconMarkup('play') + '</button>'
      + '</div>';

    doc.body.appendChild(wrap);

    var q = function (sel) { return wrap.querySelector(sel); };
    ui = {
      toast: q('.hf-player__toast'),
      panel: q('.hf-player__panel'),
      tabList: q('#hf-player-tab-list'),
      tabLrc: q('#hf-player-tab-lrc'),
      paneList: q('#hf-player-pane-list'),
      paneLrc: q('#hf-player-pane-lrc'),
      count: q('.hf-player__count'),
      close: q('.hf-player__close'),
      list: q('.hf-player__list'),
      lrc: q('.hf-player__lrc'),
      coverBtn: q('.hf-player__cover-btn'),
      cover: q('.hf-player__bar .hf-player__cover'),
      title: q('.hf-player__title'),
      artist: q('.hf-player__artist'),
      prev: q('.hf-player__prev'),
      play: q('.hf-player__play'),
      next: q('.hf-player__next'),
      mode: q('.hf-player__mode'),
      badge: q('.hf-player__mode-badge'),
      cur: q('.hf-player__cur'),
      dur: q('.hf-player__dur'),
      seek: q('.hf-player__seek'),
      spin: q('.hf-player__spin'),
      resume: q('.hf-player__resume'),
      mute: q('.hf-player__mute'),
      vol: q('.hf-player__vol'),
      listToggle: q('.hf-player__list-toggle'),
      collapse: q('.hf-player__collapse'),
      mini: q('.hf-player__mini'),
      miniCover: q('.hf-player__mini-cover'),
      miniImg: q('.hf-player__mini .hf-player__cover'),
      miniToggle: q('.hf-player__mini-toggle'),
      navToggle: doc.getElementById('global_player_toggle')
    };

    ['close', 'music', 'prev', 'play', 'next', 'loop', 'volume', 'playlist', 'minimize', 'pause', 'volume-mute', 'shuffle'].forEach(ensureSymbol);
    ui.list.style.setProperty('--hf-player-list-h', settings.listHeight + 'px');
    ui.lrc.style.setProperty('--hf-player-list-h', settings.listHeight + 'px');
    syncSlider(ui.vol, volume * 100);
  }

  function setVisible(v) {
    if (ui.navToggle) {
      ui.navToggle.classList.toggle('is-disabled', !v);
      ui.navToggle.setAttribute('aria-disabled', String(!v));
      ui.navToggle.tabIndex = v ? 0 : -1;
    }
    if (visible === v) return;
    visible = v;
    wrap.hidden = !v;
    root.classList.toggle('hf-player-active', v);
    if (v) root.dataset.hfPlayer = mini ? 'mini' : 'bar';
    else delete root.dataset.hfPlayer;
  }

  function syncSlider(input, value) {
    var min = parseFloat(input.min) || 0;
    var max = parseFloat(input.max);
    if (!isFinite(max)) max = 100;
    var pct = max > min ? ((value - min) / (max - min)) * 100 : 0;
    input.style.setProperty('--hf-slider-fill', clamp(pct, 0, 100).toFixed(2) + '%');
  }

  function toast(msg, bad) {
    ui.toast.textContent = msg;
    ui.toast.classList.toggle('is-bad', !!bad);
    ui.toast.classList.add('is-open');
    if (toastTimer) window.clearTimeout(toastTimer);
    toastTimer = window.setTimeout(function () {
      ui.toast.classList.remove('is-open');
      toastTimer = 0;
    }, bad ? 5200 : 2600);
  }

  /* ==================== 渲染 ==================== */

  function renderMeta() {
    var t = current;
    ui.title.textContent = t ? t.name : '未在播放';
    ui.artist.textContent = t ? t.artist : '';
    ui.title.title = t ? (t.name + (t.artist ? ' - ' + t.artist : '')) : '';
    var covers = [ui.cover, ui.miniImg];
    for (var i = 0; i < covers.length; i++) {
      var img = covers[i];
      var box = img.parentNode;
      if (t && t.cover) {
        if (img.getAttribute('src') !== t.cover) img.setAttribute('src', t.cover);
        img.hidden = false;
        box.classList.add('has-cover');
      } else {
        img.hidden = true;
        img.removeAttribute('src');
        box.classList.remove('has-cover');
      }
    }
    updateMediaSession();
  }

  function renderPlayState() {
    var playing = audio && !audio.paused && !audio.ended;
    var label = playing ? '暂停' : '播放';
    swapIcon(ui.play, playing ? 'pause' : 'play', label);
    swapIcon(ui.miniToggle, playing ? 'pause' : 'play', label);
    ui.spin.hidden = true;
    if ('mediaSession' in navigator) {
      try { navigator.mediaSession.playbackState = playing ? 'playing' : 'paused'; } catch (e) { /* ignore */ }
    }
    markActiveRow();
  }

  function renderMode() {
    var nextMode = MODES[(MODES.indexOf(mode) + 1) % MODES.length];
    var label = '循环模式：' + MODE_TEXT[mode] + '，点击切换为' + MODE_TEXT[nextMode];
    swapIcon(ui.mode, mode === 'shuffle' ? 'shuffle' : 'loop', label);
    ui.mode.classList.toggle('is-alt', mode !== 'list');
    ui.badge.hidden = mode !== 'single';
  }

  function renderVolume() {
    var v = muted ? 0 : volume;
    ui.vol.value = String(Math.round(v * 100));
    syncSlider(ui.vol, v * 100);
    swapIcon(ui.mute, v === 0 ? 'volume-mute' : 'volume', v === 0 ? '取消静音' : '静音');
  }

  function rowEl(i) {
    var t = list[i];
    var li = el('li');
    var b = el('button', 'hf-player__row');
    b.type = 'button';
    b.dataset.i = String(i);
    b.dataset.key = t.key;
    if (i === index) { b.classList.add('is-active'); b.setAttribute('aria-current', 'true'); }
    if (failed[t.key]) b.classList.add('is-failed');
    b.appendChild(el('span', 'hf-player__row-i', String(i + 1)));
    var main = el('span', 'hf-player__row-main');
    main.appendChild(el('span', 'hf-player__row-name', t.name));
    main.appendChild(el('span', 'hf-player__row-artist', t.artist));
    b.appendChild(main);
    var state = el('span', 'hf-player__row-state');
    if (i === index) state.appendChild(iconSvg('music'));
    b.appendChild(state);
    b.title = t.name + (t.artist ? ' - ' + t.artist : '');
    li.appendChild(b);
    return li;
  }

  function appendChunk() {
    var old = ui.list.querySelector('.hf-player__more');
    if (old) old.remove();
    var frag = doc.createDocumentFragment();
    var end = Math.min(list.length, listRendered + CHUNK);
    for (var i = listRendered; i < end; i++) frag.appendChild(rowEl(i));
    ui.list.appendChild(frag);
    listRendered = end;
    if (listRendered >= list.length) return;
    var more = el('li', 'hf-player__more', '加载更多…');
    ui.list.appendChild(more);
    if (typeof IntersectionObserver === 'function') {
      if (listObserver) listObserver.disconnect();
      listObserver = new IntersectionObserver(function (entries) {
        for (var k = 0; k < entries.length; k++) {
          if (entries[k].isIntersecting) {
            if (listObserver) { listObserver.disconnect(); listObserver = null; }
            appendChunk();
            return;
          }
        }
      }, { root: ui.list, rootMargin: '160px' });
      listObserver.observe(more);
    } else {
      more.textContent = '点击加载更多';
      more.addEventListener('click', appendChunk, { once: true });
    }
  }

  function renderList() {
    listDirty = false;
    if (listObserver) { listObserver.disconnect(); listObserver = null; }
    ui.list.textContent = '';
    listRendered = 0;
    ui.count.textContent = list.length ? (list.length + ' 首') : '';
    if (!list.length) {
      ui.list.appendChild(el('li', 'hf-player__empty', '暂无可播放曲目'));
      return;
    }
    appendChunk();
  }

  function markActiveRow() {
    var prev = ui.list.querySelector('.hf-player__row.is-active');
    if (prev) {
      prev.classList.remove('is-active');
      prev.removeAttribute('aria-current');
      var ps = prev.querySelector('.hf-player__row-state');
      if (ps) ps.textContent = '';
    }
    if (index < 0 || index >= listRendered) return;
    var row = ui.list.querySelector('.hf-player__row[data-i="' + index + '"]');
    if (!row) return;
    row.classList.add('is-active');
    row.setAttribute('aria-current', 'true');
    var st = row.querySelector('.hf-player__row-state');
    if (st && !st.firstChild) st.appendChild(iconSvg('music'));
  }

  function scrollRowIntoView() {
    if (!panelOpen || tab !== 'list' || index < 0 || index >= listRendered) return;
    var row = ui.list.querySelector('.hf-player__row[data-i="' + index + '"]');
    if (!row) return;
    var top = row.offsetTop - ui.list.clientHeight / 2 + row.offsetHeight / 2;
    ui.list.scrollTop = Math.max(0, top);
  }

  /* ==================== 歌词 ==================== */

  function lrcCacheRead(key) {
    var e = ssBag(K_LRC)[key];
    if (e && typeof e.t === 'string' && (Date.now() - (e.ts || 0)) < LRC_TTL) return e.t;
    return null;
  }

  function lrcCacheWrite(key, text) {
    ssBag(K_LRC)[key] = { ts: Date.now(), t: text };
    ssFlush(K_LRC, LRC_BUDGET);
  }

  function parseLrc(text) {
    var lines = String(text || '').split(/\r?\n/);
    var out = [];
    for (var i = 0; i < lines.length; i++) {
      var re = /\[(\d{1,3}):(\d{1,2})(?:[.:](\d{1,3}))?]/g;
      var m, times = [];
      while ((m = re.exec(lines[i]))) {
        times.push(parseInt(m[1], 10) * 60 + parseInt(m[2], 10) + (m[3] ? parseFloat('0.' + m[3]) : 0));
      }
      if (!times.length) continue;
      var txt = lines[i].replace(/\[[^\]]*]/g, '').trim();
      if (!txt) continue;
      for (var k = 0; k < times.length; k++) out.push({ t: times[k], s: txt });
    }
    out.sort(function (a, b) { return a.t - b.t; });
    return out;
  }

  function renderLyrics(text) {
    var rows = parseLrc(text);
    ui.lrc.textContent = '';
    lrcTimes = [];
    lrcIndex = -1;
    if (!rows.length) {
      lrcTimes = [];
      ui.lrc.appendChild(el('div', 'hf-player__empty', '暂无歌词'));
      return;
    }
    var frag = doc.createDocumentFragment();
    for (var i = 0; i < rows.length; i++) {
      var b = el('button', 'hf-player__lrc-line', rows[i].s);
      b.type = 'button';
      b.dataset.t = String(rows[i].t);
      frag.appendChild(b);
      lrcTimes.push(rows[i].t);
    }
    ui.lrc.appendChild(frag);
    syncLyric(audio ? audio.currentTime : 0, true);
  }

  function ensureLyrics() {
    var t = current;
    var key = t ? t.key : '';
    if (key === lrcKey && ui.lrc.firstChild) return;
    lrcKey = key;
    lrcTimes = [];
    lrcIndex = -1;
    ui.lrc.textContent = '';
    if (!t || !t.lrc) {
      ui.lrc.appendChild(el('div', 'hf-player__empty', '暂无歌词'));
      return;
    }
    var cached = lrcCacheRead(key);
    if (cached !== null) { renderLyrics(cached); return; }
    ui.lrc.appendChild(el('div', 'hf-player__empty', '歌词加载中…'));
    var p = lrcFlight.get(key);
    if (!p) {
      p = fetch(t.lrc, { credentials: 'same-origin' })
        .then(function (r) { return r.ok ? r.text() : ''; })
        .catch(function () { return ''; })
        .then(function (text) {
          lrcFlight.delete(key);
          lrcCacheWrite(key, text);
          return text;
        });
      lrcFlight.set(key, p);
    }
    p.then(function (text) {
      if (lrcKey === key) renderLyrics(text);
    });
  }

  function syncLyric(sec, force) {
    if (!lrcTimes.length) return;
    if (!force && Date.now() < lrcHold) return;
    // lrcTimes 单位是秒（与 data-t / currentTime 一致），二分找最后一句已到的歌词
    var lo = 0, hi = lrcTimes.length - 1, i = -1;
    while (lo <= hi) {
      var mid = (lo + hi) >> 1;
      if (lrcTimes[mid] <= sec) { i = mid; lo = mid + 1; } else { hi = mid - 1; }
    }
    if (i < 0) i = 0;
    if (i === lrcIndex) return;
    var nodes = ui.lrc.children;
    if (lrcIndex >= 0 && nodes[lrcIndex]) nodes[lrcIndex].classList.remove('is-active');
    lrcIndex = i;
    var node = nodes[i];
    if (!node) return;
    node.classList.add('is-active');
    var top = node.offsetTop - ui.lrc.clientHeight / 2 + node.offsetHeight / 2;
    ui.lrc.scrollTop = Math.max(0, top);
  }

  /* ==================== 播放引擎 ==================== */

  function bindAudio() {
    audio = new Audio();
    audio.preload = 'none';
    audio.volume = volume;
    audio.muted = muted;

    audio.addEventListener('loadedmetadata', function () {
      var d = audio.duration;
      ui.dur.textContent = fmtTime(d);
      applySeekTarget();
      lastSec = -1;
      lastFill = -1;
      paintProgress(true);
    });

    audio.addEventListener('play', function () {
      ui.resume.hidden = true;
      renderPlayState();
      startTick();
      saveState(true);
    });

    audio.addEventListener('playing', function () {
      failStreak = 0;
      ui.spin.hidden = true;
      renderPlayState();
      startTick();
    });

    audio.addEventListener('pause', function () {
      renderPlayState();
      stopTick();
      paintProgress(true);
      saveState(true);
    });

    audio.addEventListener('waiting', function () { ui.spin.hidden = false; });
    audio.addEventListener('canplay', function () { ui.spin.hidden = true; applySeekTarget(); });
    audio.addEventListener('progress', applySeekTarget);

    audio.addEventListener('ended', function () {
      if (!intent) return;
      if (mode === 'single') {
        try { audio.currentTime = 0; } catch (e) { /* ignore */ }
        attemptPlay();
        return;
      }
      next(false);
    });

    audio.addEventListener('error', function () {
      handleFailure('音源不可用');
    });

    // timeupdate 约 4Hz：只做节流落盘，UI 交给 rAF
    audio.addEventListener('timeupdate', function () { saveState(false); });

    audio.addEventListener('volumechange', function () {
      volume = audio.muted ? volume : audio.volume;
      muted = audio.muted;
      renderVolume();
    });
  }

  function applySeekTarget() {
    // 恢复上次进度：可 seek 区间就绪后才写，成功后清零
    if (seekTarget > 0 && seekTo(seekTarget)) seekTarget = 0;
  }

  function applyTrack(t, opts) {
    opts = opts || {};
    if (!t || !t.url) return false;
    current = t;
    loadSeq++;
    audio.preload = opts.preload || 'metadata';
    audio.src = t.url;          // 单实例复用，不新建 Audio
    audio.load();
    audio.volume = volume;
    audio.muted = muted;
    seekTarget = opts.startTime > 0 ? opts.startTime : 0;
    ui.resume.hidden = true;
    lastSec = -1;
    lastFill = -1;
    ui.cur.textContent = fmtTime(seekTarget);
    ui.dur.textContent = '0:00';
    ui.seek.value = '0';
    syncSlider(ui.seek, 0);
    lrcKey = '';
    renderMeta();
    renderPlayState();
    if (panelOpen && tab === 'lrc') ensureLyrics();
    if (opts.play) attemptPlay();
    saveState(true);
    return true;
  }

  function loadTrack(i, opts) {
    if (i < 0 || i >= list.length) return false;
    opts = opts || {};
    var old = index;
    index = i;
    // 随机模式下用历史栈支持「上一首」
    if (opts.record !== false && old >= 0 && old !== i) {
      history.push(old);
      if (history.length > 60) history.shift();
    }
    var ok = applyTrack(list[i], opts);
    if (ok) {
      markActiveRow();
      scrollRowIntoView();
    }
    return ok;
  }

  function attemptPlay() {
    if (!audio || !audio.src) return;
    intent = true;
    ui.resume.hidden = true;
    var sourceSeq = loadSeq;
    var p = audio.play();
    if (p && typeof p.then === 'function') {
      p.catch(function (err) {
        if (!intent || sourceSeq !== loadSeq) return;
        var n = err && err.name;
        if (n === 'NotAllowedError') {
          intent = false;
          ui.resume.hidden = false;
          renderPlayState();
          toast('浏览器阻止了播放，请再次点击「播放」');
          saveState(true);
        } else if (n === 'AbortError') {
          /* 被新的 load/pause 打断，忽略 */
        } else {
          handleFailure('无法播放该音源');
        }
      });
    }
  }

  function userPlay() {
    if (!current) {
      if (!list.length) { toast('播放列表为空', true); return; }
      loadTrack(mode === 'shuffle' ? Math.floor(Math.random() * list.length) : 0, { play: true });
      return;
    }
    attemptPlay();
  }

  function userPause() {
    intent = false;
    ui.resume.hidden = true;
    audio.pause();
    saveState(true);
  }

  function toggle() {
    if (audio.paused || audio.ended) userPlay(); else userPause();
  }

  function next(user) {
    if (!list.length) return;
    if (user) failStreak = 0;
    var i;
    if (mode === 'shuffle' && list.length > 1) {
      do { i = Math.floor(Math.random() * list.length); } while (i === index);
    } else {
      i = index < 0 ? 0 : (index + 1) % list.length;
    }
    loadTrack(i, { play: true });
  }

  function prev() {
    if (!list.length) return;
    failStreak = 0;
    var i;
    if (mode === 'shuffle' && history.length) i = history.pop();
    else i = index <= 0 ? list.length - 1 : index - 1;
    loadTrack(i, { play: true, record: false });
  }

  /** 失败降级：标记失效 → 自动下一首 → 连续失败到上限则停止并提示 */
  function handleFailure(reason) {
    ui.spin.hidden = true;
    if (!current || !intent) return;
    if (failHandled === loadSeq) return;   // 同一次换源只降级一次
    failHandled = loadSeq;
    failed[current.key] = 1;
    failStreak++;
    var row = ui.list.querySelector('.hf-player__row[data-key="' + current.key + '"]');
    if (row) row.classList.add('is-failed');
    var limit = Math.min(Math.max(list.length, 1), MAX_FAIL);
    var allFailed = list.length > 0 && list.every(function (t) { return failed[t.key]; });
    if (failStreak >= limit || allFailed || list.length <= 1) {
      intent = false;
      audio.pause();
      renderPlayState();
      toast('播放失败：' + reason + '。已停止自动跳歌，可手动选择其它曲目。', true);
      saveState(true);
      return;
    }
    toast('「' + current.name + '」' + reason + '，已跳到下一首（' + failStreak + '/' + limit + '）', true);
    next(false);
  }

  function setMode(m) {
    mode = MODES.indexOf(m) >= 0 ? m : 'list';
    renderMode();
    saveState(true);
  }

  function cycleMode() {
    setMode(MODES[(MODES.indexOf(mode) + 1) % MODES.length]);
    toast('播放模式：' + MODE_TEXT[mode]);
  }

  /* ==================== 进度 UI（rAF） ==================== */

  function shouldTick() {
    return !!audio && !audio.paused && !doc.hidden && !mini && visible;
  }

  function startTick() {
    if (!rafId && shouldTick()) rafId = window.requestAnimationFrame(tick);
  }

  function stopTick() {
    if (rafId) { window.cancelAnimationFrame(rafId); rafId = 0; }
  }

  function tick() {
    rafId = 0;
    if (!shouldTick()) return;
    paintProgress(false);
    if (panelOpen && tab === 'lrc' && lrcTimes.length) syncLyric(audio.currentTime, false);
    rafId = window.requestAnimationFrame(tick);
  }

  function paintProgress(force) {
    if (!audio) return;
    var d = audio.duration;
    var t = audio.currentTime || 0;
    if (!seeking && isFinite(d) && d > 0) {
      var pct = (t / d) * 100;
      if (force || Math.abs(pct - lastFill) > 0.08) {
        lastFill = pct;
        var raw = Math.round((t / d) * 1000);
        ui.seek.value = String(raw);
        syncSlider(ui.seek, raw);
      }
    }
    var sec = Math.floor(t);
    if (force || sec !== lastSec) {
      lastSec = sec;
      ui.cur.textContent = fmtTime(t);
      ui.seek.setAttribute('aria-valuetext', fmtTime(t) + ' / ' + fmtTime(d));
    }
  }

  /* ==================== 面板 / 收起 ==================== */

  function openPanel(v) {
    panelOpen = !!v;
    ui.panel.classList.toggle('is-open', panelOpen);
    ui.panel.setAttribute('aria-hidden', panelOpen ? 'false' : 'true');
    if (panelOpen) ui.panel.removeAttribute('inert');
    else ui.panel.setAttribute('inert', '');
    ui.listToggle.setAttribute('aria-expanded', panelOpen ? 'true' : 'false');
    if (ui.navToggle) ui.navToggle.setAttribute('aria-expanded', String(panelOpen));
    if (panelOpen) {
      if (listDirty) renderList();
      if (tab === 'lrc') ensureLyrics();
      scrollRowIntoView();
    }
    saveState(true);
  }

  function setTab(name) {
    tab = name === 'lrc' ? 'lrc' : 'list';
    var isList = tab === 'list';
    ui.tabList.setAttribute('aria-selected', isList ? 'true' : 'false');
    ui.tabLrc.setAttribute('aria-selected', isList ? 'false' : 'true');
    ui.paneList.hidden = !isList;
    ui.paneLrc.hidden = isList;
    if (panelOpen) {
      if (isList) { if (listDirty) renderList(); scrollRowIntoView(); }
      else ensureLyrics();
    }
    saveState(true);
  }

  function setMini(v) {
    mini = !!v;
    wrap.dataset.state = mini ? 'mini' : 'bar';
    if (visible) root.dataset.hfPlayer = mini ? 'mini' : 'bar';
    if (mini) {
      openPanel(false);
      stopTick();
    } else {
      paintProgress(true);
      startTick();
    }
    saveState(true);
  }

  /* ==================== 列表合并 ==================== */

  function addTracks(tracks, keep) {
    var added = 0;
    var seen = Object.create(null);
    list.forEach(function (t) { seen[t.key] = 1; });
    tracks.forEach(function (t) {
      if (!t || !t.url || seen[t.key]) return;
      seen[t.key] = 1;
      list.push(t);
      added++;
      if (keep && extras.length < MAX_EXTRAS && !extras.some(function (x) { return x.key === t.key; })) extras.push(t);
    });
    if (added) {
      listDirty = true;
      if (panelOpen && tab === 'list') renderList();
      else ui.count.textContent = list.length + ' 首';
      saveState(true);
    }
    return added;
  }

  function finishList() {
    // 合并文内加入并持久化过的曲目
    if (extras.length) addTracks(extras, false);
    if (previousTrack) {
      var pendingTrack = previousTrack;
      previousTrack = null;
      var restored = !current && list.find(function (track) { return track.key === pendingTrack.key; });
      if (restored) {
        applyTrack(restored, {
          startTime: pendingTrack.time,
          preload: 'metadata',
          record: false
        });
      }
    }
    if (current) {
      var i = -1;
      for (var k = 0; k < list.length; k++) { if (list[k].key === current.key) { i = k; break; } }
      if (i >= 0) index = i;
      else { list.unshift(current); index = 0; }
    } else if (list.length) {
      var start = settings.order === 'random' ? Math.floor(Math.random() * list.length) : 0;
      index = start;
      applyTrack(list[start], { preload: settings.preload, record: false });
    }
    listDirty = true;
    ui.count.textContent = list.length ? (list.length + ' 首') : '';
    if (panelOpen && tab === 'list') renderList();
    markActiveRow();
    setVisible(list.length > 0 || !!current);
    if (!list.length && !current) return;
  }

  function resolveSources() {
    if (!sources.length) { finishList(); return; }
    resolveDescs(sources).then(function (tracks) {
      var seen = Object.create(null);
      list = [];
      tracks.forEach(function (t) {
        if (!seen[t.key]) { seen[t.key] = 1; list.push(t); }
      });
      finishList();
    });
  }

  /* ==================== 文内 [hplayer] ==================== */

  function descLabel(d) {
    if (d.kind === 'local') return d.name;
    var s = SERVER_TEXT[d.server] || d.server;
    var t = d.type === 'song' ? '单曲' : (d.type === 'playlist' ? '歌单' : (d.type === 'album' ? '专辑' : '歌手'));
    return s + t + ' ' + d.id;
  }

  function buildContentCard(descs) {
    var card = el('div', 'hf-player-content hf-card');
    var head = el('div', 'hf-player-content__head');
    var ic = iconSvg('music');
    ic.classList.add('hf-player-content__icon');
    head.appendChild(ic);
    head.appendChild(el('span', 'hf-player-content__title', '文章音乐'));
    head.appendChild(el('span', 'hf-player-content__count', descs.length + ' 首'));
    var acts = el('div', 'hf-player-content__acts');
    var addBtn = el('button', 'hf-btn hf-btn--subtle');
    addBtn.type = 'button';
    addBtn.appendChild(iconSvg('playlist'));
    addBtn.appendChild(el('span', null, '加入列表'));
    var playBtn = el('button', 'hf-btn hf-btn--accent');
    playBtn.type = 'button';
    playBtn.appendChild(iconSvg('play'));
    playBtn.appendChild(el('span', null, '播放'));
    acts.appendChild(addBtn);
    acts.appendChild(playBtn);
    head.appendChild(acts);
    card.appendChild(head);

    var ul = el('ul', 'hf-player-content__list');
    var show = Math.min(descs.length, 20);
    for (var i = 0; i < show; i++) {
      (function (d) {
        var li = el('li', 'hf-player-content__row');
        var name = el('span', 'hf-player-content__name', descLabel(d));
        if (d.kind === 'local' && d.artist) name.appendChild(el('small', null, d.artist));
        li.appendChild(name);
        var b = el('button', 'hf-btn hf-btn--subtle', '播放');
        b.type = 'button';
        b.setAttribute('aria-label', '播放 ' + descLabel(d));
        b.addEventListener('click', function () {
          b.disabled = true;
          resolveDesc(d).then(function (tracks) {
            b.disabled = false;
            if (!tracks.length) { toast('该音源解析失败', true); return; }
            addTracks(tracks, true);
            playByKey(tracks[0].key);
          });
        });
        li.appendChild(b);
        ul.appendChild(li);
      })(descs[i]);
    }
    if (descs.length > show) ul.appendChild(el('li', 'hf-player-content__row', '仅显示前 ' + show + ' 首，共 ' + descs.length + ' 首'));
    card.appendChild(ul);

    addBtn.addEventListener('click', function () {
      addBtn.disabled = true;
      resolveDescs(descs).then(function (tracks) {
        addBtn.disabled = false;
        var n = addTracks(tracks, true);
        toast(n ? ('已加入播放列表 ' + n + ' 首') : '这些曲目已在播放列表中');
      });
    });

    playBtn.addEventListener('click', function () {
      playBtn.disabled = true;
      resolveDescs(descs).then(function (tracks) {
        playBtn.disabled = false;
        if (!tracks.length) { toast('该音源解析失败', true); return; }
        addTracks(tracks, true);
        playByKey(tracks[0].key);
      });
    });

    return card;
  }

  function playByKey(key) {
    for (var i = 0; i < list.length; i++) {
      if (list[i].key === key) {
        setVisible(true);
        loadTrack(i, { play: true });
        return true;
      }
    }
    return false;
  }

  function mountContentPlayers() {
    var nodes = doc.querySelectorAll('.fp_aplayer.player-content');
    for (var i = 0; i < nodes.length; i++) {
      var node = nodes[i];
      if (node.dataset.hfMounted === '1') continue;
      node.dataset.hfMounted = '1';
      var descs = readDescriptors(node);
      node.className = 'hf-player-content-host';
      node.textContent = '';
      if (!descs.length) continue;
      node.appendChild(buildContentCard(descs));
    }
  }

  /* ==================== MediaSession ==================== */

  function updateMediaSession() {
    if (!('mediaSession' in navigator) || typeof window.MediaMetadata !== 'function' || !current) return;
    try {
      navigator.mediaSession.metadata = new window.MediaMetadata({
        title: current.name,
        artist: current.artist,
        artwork: current.cover ? [{ src: current.cover, sizes: '90x90' }] : []
      });
    } catch (e) { /* 忽略 */ }
  }

  function bindMediaSession() {
    if (!('mediaSession' in navigator)) return;
    var ms = navigator.mediaSession;
    var set = function (name, fn) { try { ms.setActionHandler(name, fn); } catch (e) { /* 不支持 */ } };
    set('play', function () { userPlay(); });
    set('pause', function () { userPause(); });
    set('previoustrack', function () { prev(); });
    set('nexttrack', function () { next(true); });
    set('seekto', function (d) {
      if (!audio || !isFinite(audio.duration)) return;
      if (typeof d.seekTime === 'number' && seekTo(d.seekTime)) paintProgress(true);
    });
  }

  /* ==================== 事件绑定 ==================== */

  function bindEvents() {
    ui.play.addEventListener('click', toggle);
    ui.miniToggle.addEventListener('click', function (ev) { ev.stopPropagation(); toggle(); });
    ui.prev.addEventListener('click', function () { prev(); });
    ui.next.addEventListener('click', function () { next(true); });
    ui.mode.addEventListener('click', cycleMode);
    ui.resume.addEventListener('click', function () { userPlay(); });
    ui.coverBtn.addEventListener('click', function () { openPanel(!panelOpen); });
    ui.miniCover.addEventListener('click', function () { setMini(false); openPanel(true); });
    ui.collapse.addEventListener('click', function () {
      setMini(true);
      var trigger = ui.miniCover.getClientRects().length ? ui.miniCover : ui.navToggle;
      if (trigger) trigger.focus({ preventScroll: true });
    });
    ui.listToggle.addEventListener('click', function () { openPanel(!panelOpen); });
    ui.close.addEventListener('click', function () { openPanel(false); ui.listToggle.focus(); });
    ui.tabList.addEventListener('click', function () { setTab('list'); });
    ui.tabLrc.addEventListener('click', function () { setTab('lrc'); });

    ui.mute.addEventListener('click', function () {
      muted = !muted;
      audio.muted = muted;
      if (!muted && volume === 0) { volume = 0.5; audio.volume = volume; }
      renderVolume();
      saveState(true);
    });

    ui.vol.addEventListener('input', function () {
      volume = clamp(parseFloat(ui.vol.value) / 100, 0, 1);
      muted = volume === 0;
      audio.volume = volume;
      audio.muted = muted;
      syncSlider(ui.vol, volume * 100);
      swapIcon(ui.mute, muted ? 'volume-mute' : 'volume', muted ? '取消静音' : '静音');
      saveState(false);
    });

    // 进度：input 预览（拖拽中不写 currentTime），change 提交
    ui.seek.addEventListener('input', function () {
      seeking = true;
      var d = audio.duration;
      var raw = clamp(parseFloat(ui.seek.value) || 0, 0, 1000);
      var ratio = raw / 1000;
      syncSlider(ui.seek, raw);
      var t = isFinite(d) && d > 0 ? ratio * d : 0;
      ui.cur.textContent = fmtTime(t);
      ui.seek.setAttribute('aria-valuetext', fmtTime(t) + ' / ' + fmtTime(d));
    });
    ui.seek.addEventListener('change', function () {
      var d = audio.duration;
      var ratio = clamp(parseFloat(ui.seek.value) / 1000, 0, 1);
      if (isFinite(d) && d > 0) seekTo(ratio * d);
      seeking = false;
      lastFill = -1;
      lastSec = -1;
      paintProgress(true);
      if (panelOpen && tab === 'lrc') syncLyric(audio.currentTime, true);
      saveState(true);
    });

    // 列表 / 歌词：委托，不给每行绑监听
    ui.list.addEventListener('click', function (ev) {
      var b = ev.target.closest ? ev.target.closest('.hf-player__row') : null;
      if (!b) return;
      var i = parseInt(b.dataset.i, 10);
      if (!isFinite(i)) return;
      failStreak = 0;
      if (i === index) { toggle(); return; }
      loadTrack(i, { play: true });
    });

    ui.lrc.addEventListener('click', function (ev) {
      var b = ev.target.closest ? ev.target.closest('.hf-player__lrc-line') : null;
      if (!b || !isFinite(audio.duration)) return;
      var t = parseFloat(b.dataset.t);
      if (!isFinite(t)) return;
      seekTo(t);
      lrcHold = 0;
      paintProgress(true);
      syncLyric(audio.currentTime, true);
    });

    // 用户手动滚动歌词时，暂停自动跟随 3s
    var hold = function () { lrcHold = Date.now() + 3000; };
    ui.lrc.addEventListener('wheel', hold, { passive: true });
    ui.lrc.addEventListener('touchmove', hold, { passive: true });

    // 顶部导航的播放列表开关（原主题 #global_player_toggle）
    var navToggle = ui.navToggle;
    if (navToggle) {
      navToggle.setAttribute('role', 'button');
      navToggle.setAttribute('aria-controls', 'hf-player-panel');
      navToggle.setAttribute('aria-expanded', 'false');
      navToggle.addEventListener('keydown', function (ev) {
        if (ev.key !== 'Enter' && ev.key !== ' ') return;
        ev.preventDefault();
        if (!ev.repeat) navToggle.click();
      });
      navToggle.addEventListener('click', function (ev) {
        ev.preventDefault();
        if (!visible) return;
        if (mini) setMini(false);
        openPanel(!panelOpen);
        if (panelOpen) ui.play.focus({ preventScroll: true });
      });
    }

    doc.addEventListener('keydown', function (ev) {
      if (ev.key === 'Escape' && panelOpen) {
        openPanel(false);
        ui.listToggle.focus();
      }
    }, SIG);

    doc.addEventListener('visibilitychange', function () {
      if (doc.hidden) {
        stopTick();
        saveState(true);
      } else {
        paintProgress(true);
        startTick();
      }
    }, SIG);

    window.addEventListener('pagehide', function () {
      stopTick();
      userPause();
    }, SIG);

    // 多标签页：记录其它标签页的落盘，暂停态的本页不抢状态所有权
    window.addEventListener('storage', function (ev) {
      if (ev.key !== K_STATE || !ev.newValue) return;
      var s = null;
      try { s = JSON.parse(ev.newValue); } catch (e) { return; }
      if (s && s.tab && s.tab !== TAB_ID) {
        foreign.ts = s.ts || 0;
        foreign.playing = !!s.playing;
      }
    }, SIG);

    // bfcache 返回：保持暂停并重新对齐进度
    window.addEventListener('pageshow', function (ev) {
      if (!ev.persisted) return;
      renderPlayState();
      paintProgress(true);
    }, SIG);

    if (motionQuery) {
      var onMotion = function () { ui.lrc.style.scrollBehavior = reduced() ? 'auto' : ''; };
      if (typeof motionQuery.addEventListener === 'function') motionQuery.addEventListener('change', onMotion);
      onMotion();
    }
  }

  /* ==================== 恢复与启动 ==================== */

  function applySavedState(st) {
    if (!st) {
      mode = settings.order === 'random' ? 'shuffle' : 'list';
      renderMode();
      renderVolume();
      return;
    }
    if (MODES.indexOf(st.mode) >= 0) mode = st.mode;
    else mode = settings.order === 'random' ? 'shuffle' : 'list';
    if (typeof st.vol === 'number' && isFinite(st.vol)) volume = clamp(st.vol, 0, 1);
    muted = !!st.muted;
    audio.volume = volume;
    audio.muted = muted;
    tab = (st.tabView === 'lrc' || st.tab === 'lrc') ? 'lrc' : 'list';
    var staleQueue = String(st.cacheVersion || '') !== cacheVersion;
    if (!staleQueue && Array.isArray(st.extras)) {
      extras = st.extras.filter(function (track) { return !isLegacyProxyTrack(track); })
        .map(makeTrack).filter(Boolean).slice(0, MAX_EXTRAS);
    }
    renderMode();
    renderVolume();

    var t = st.track && st.track.url ? makeTrack(st.track) : null;
    if (t && (staleQueue || isLegacyProxyTrack(t))) {
      // 旧代理地址从新版歌单重新获取，并保留仍在公开歌单中的播放进度。
      previousTrack = { key: t.key, time: typeof st.time === 'number' ? st.time : 0 };
    } else if (t) {
      applyTrack(t, {
        startTime: typeof st.time === 'number' ? st.time : 0,
        preload: 'metadata',
        record: false
      });
      setVisible(true);
    }
    setTab(tab);
  }

  function init() {
    var globalNode = doc.querySelector('.fp_aplayer.player-global');
    settings = readSettings(globalNode);
    sources = readDescriptors(globalNode);

    // 旧版自动保存 mini:false，不能用它推断读者主动展开过。仅新偏好恢复展开。
    var st = readState();
    mini = !st || st.layout !== 'bar';
    buildUI();
    bindAudio();
    bindEvents();
    bindMediaSession();

    applySavedState(st);
    mountContentPlayers();

    if (!sources.length && !current) {
      setVisible(false);
    } else {
      setVisible(true);
    }

    resolveSources();

    // 调试 / 外部集成入口（也用于自动化验收）
    window.HFPlayer = {
      play: userPlay,
      pause: userPause,
      toggle: toggle,
      next: function () { next(true); },
      prev: prev,
      setMode: setMode,
      openPanel: openPanel,
      mountContent: mountContentPlayers,
      setMini: setMini,
      setTab: setTab,
      addTracks: function (tracks) { return addTracks(tracks.map(makeTrack).filter(Boolean), true); },
      seek: function (sec) {
        var ok = seekTo(sec);
        paintProgress(true);
        return ok;
      },
      state: function () {
        return {
          count: list.length, index: index, key: current ? current.key : '', name: current ? current.name : '',
          mode: mode, mini: mini, panelOpen: panelOpen, tab: tab, volume: volume, muted: muted,
          paused: audio.paused, time: audio.currentTime, duration: audio.duration,
          pendingResume: !ui.resume.hidden, failStreak: failStreak, visible: visible,
          ticking: !!rafId, rendered: listRendered, lrcLines: lrcTimes.length
        };
      },
      audio: audio
    };
  }

  if (doc.readyState === 'loading') doc.addEventListener('DOMContentLoaded', init, { once: true });
  else init();
})();
