<?php
/**
 * UA.php —— 移植自 原主题 libs/component/UA.php。
 *
 * 保留原有的浏览器 / 操作系统识别顺序与 title 文案；
 * 视觉层替换：icon 字段不再是 fontawesome / iconfont 类名，
 * 而是 assets/icons/*.svg 的 Fluent 图标名，可直接交给 hf_icon() 渲染。
 *
 * 已删除原时光机 say 页面专属的 UA 方法（该页面已取消）。
 */

if (!defined('ABSPATH')) exit;

class HF_UA
{
    public $ua;

    /** @var array 请求内缓存：UA 串 => 解析结果 */
    private static $cache = array();

    public function __construct($ua = '')
    {
        $this->ua = (string) $ua;
    }

    public function returnBrowser()
    {
        $ua = $this->ua;
        if (isset(self::$cache['b:' . $ua])) {
            return self::$cache['b:' . $ua];
        }

        $title = __('未知浏览器', 'fluentpress');
        $icon = 'globe';

        if (preg_match('/rv:(11.0)/i', $ua, $matches)) {
            $title = 'Internet Explorer ' . $matches[1];
            $icon = 'globe'; // ie11
        } elseif (preg_match('#MSIE ([a-zA-Z0-9.]+)#i', $ua, $matches)) {
            $title = 'Internet Explorer ' . $matches[1];
            $icon = 'globe';
        } elseif (preg_match('#Edge/([a-zA-Z0-9.]+)#i', $ua, $matches)) {
            $title = 'Edge ' . $matches[1];
            $icon = 'globe';
        } elseif (preg_match('#Edg/([a-zA-Z0-9.]+)#i', $ua, $matches)) {
            $title = 'Edge ' . $matches[1];
            $icon = 'globe';
        } elseif (preg_match('#TheWorld ([a-zA-Z0-9.]+)#i', $ua, $matches)) {
            $title = 'TheWorld(世界之窗) ' . $matches[1];
            $icon = 'globe';
        } elseif (preg_match('#JuziBrowser#i', $ua)) {
            $title = 'Juzi(桔子)';
            $icon = 'globe';
        } elseif (preg_match('#KBrowser#i', $ua)) {
            $title = 'KBrowser(超快)';
            $icon = 'globe';
        } elseif (preg_match('#MyIE#i', $ua)) {
            $title = 'MyIE(蚂蚁)';
            $icon = 'globe';
        } elseif (preg_match('#(Firefox|Phoenix|Firebird|BonEcho|GranParadiso|Minefield|Iceweasel)/([a-zA-Z0-9.]+)#i', $ua, $matches)) {
            $title = 'Firefox ' . $matches[2];
            $icon = 'globe';
        } elseif (preg_match('#CriOS/([a-zA-Z0-9.]+)#i', $ua, $matches)) {
            $title = 'Chrome for iOS ' . $matches[1];
            $icon = 'globe';
        } elseif (preg_match('#LBBROWSER#i', $ua)) {
            $title = '猎豹';
            $icon = 'globe';
        } elseif (preg_match('#Opera.(.*)Version[ /]([a-zA-Z0-9.]+)#i', $ua, $matches)) {
            $title = 'Opera ' . $matches[2];
            $icon = 'globe';
            if (preg_match('#opera mini#i', $ua)) {
                $title = 'Opera Mini ' . $matches[2];
            }
        } elseif (preg_match('#Maxthon( |\/)([a-zA-Z0-9.]+)#i', $ua, $matches)) {
            $title = 'Maxthon(遨游) ' . $matches[2];
            $icon = 'globe';
        } elseif (preg_match('#360([a-zA-Z0-9.]+)#i', $ua, $matches)) {
            $title = '360 Browser ' . $matches[1];
            $icon = 'globe';
        } elseif (preg_match('#SE 2([a-zA-Z0-9.]+)#i', $ua, $matches)) {
            $title = 'SouGou Browser 2 ' . $matches[1];
            $icon = 'globe';
        } elseif (preg_match('#QQBrowser/([a-zA-Z0-9.]+)#i', $ua, $matches)) {
            $title = 'QQBrowser ' . $matches[1];
            $icon = 'globe';
            if (preg_match('#Mobile MQQBrowser/([a-zA-Z0-9.]+)#i', $ua, $matches)) {
                $title = 'Mobile MQQBrowser ' . $matches[1];
                $icon = 'comment';
            } elseif (preg_match('#MicroMessenger/([a-zA-Z0-9.]+)#i', $ua, $matches)) {
                $title = 'Wechat Browser ' . $matches[1];
                $icon = 'comment';
            }
        } elseif (preg_match('#MicroMessenger/([a-zA-Z0-9.]+)#i', $ua, $matches)) {
            $title = 'Wechat Browser ' . $matches[1];
            $icon = 'comment';
        } elseif (preg_match('#QQ/([a-zA-Z0-9.]+)#i', $ua, $matches)) {
            $title = 'QQ ' . $matches[1];
            $icon = 'comment';
        } elseif (preg_match('#YYE/([a-zA-Z0-9.]+)#i', $ua, $matches)) {
            $title = 'YYE ' . $matches[1];
            $icon = 'globe';
        } elseif (preg_match('#115Browser/([a-zA-Z0-9.]+)#i', $ua, $matches)) {
            $title = '115 ' . $matches[1];
            $icon = 'globe';
        } elseif (preg_match('#37abc/([a-zA-Z0-9.]+)#i', $ua, $matches)) {
            $title = '37abc ' . $matches[1];
            $icon = 'globe';
        } elseif (preg_match('#UCWEB([a-zA-Z0-9.]+)#i', $ua, $matches)) {
            $title = 'UCWEB ' . $matches[1];
            $icon = 'globe';
        } elseif (preg_match('#UBrowser/([a-zA-Z0-9.]+)#i', $ua, $matches)) {
            $title = 'UBrowser ' . $matches[1];
            $icon = 'globe';
        } elseif (preg_match('#Quark/([a-zA-Z0-9.]+)#i', $ua, $matches)) {
            $title = 'Quark ' . $matches[1];
            $icon = 'globe';
        } elseif (preg_match('#2345Explorer/([a-zA-Z0-9.]+)#i', $ua, $matches)) {
            $title = '2345Explorer ' . $matches[1];
            $icon = 'globe';
        } elseif (preg_match('#XiaoMi/MiuiBrowser/([0-9.]+)#i', $ua, $matches)) {
            $title = '小米 ' . $matches[1];
            $icon = 'phone';
        } elseif (preg_match('/WeiBo/i', $ua)) {
            $title = '微博';
            $icon = 'share';
        } elseif (preg_match('/BIDU/i', $ua)) {
            $title = '百度';
            $icon = 'search';
        } elseif (preg_match('/mailapp/i', $ua)) {
            $title = 'EmailApp';
            $icon = 'mail';
        } elseif (preg_match('/Sleipnir/i', $ua)) {
            $title = '神马';
            $icon = 'globe';
        } elseif (preg_match('/MZBrowser/i', $ua)) {
            $title = '魅族';
            $icon = 'phone';
        } elseif (preg_match('/VivoBrowser/i', $ua)) {
            $title = 'Vivo';
            $icon = 'phone';
        } elseif (preg_match('/mixia/i', $ua)) {
            $title = '米侠';
            $icon = 'globe';
        } elseif (preg_match('/CoolMarket/i', $ua)) {
            $title = '酷安';
            $icon = 'globe';
        } elseif (preg_match('/YaBrowser/i', $ua)) {
            $title = 'Yandex';
            $icon = 'globe';
        } elseif (preg_match('#Chrome/([a-zA-Z0-9.]+)#i', $ua, $matches)) {
            $title = 'Google Chrome ' . $matches[1];
            $icon = 'globe';
            if (preg_match('#OPR/([a-zA-Z0-9.]+)#i', $ua, $matches)) {
                $title = 'Opera ' . $matches[1];
                $icon = 'globe';
            }
        } elseif (preg_match('#Safari/([a-zA-Z0-9.]+)#i', $ua, $matches)) {
            $title = 'Safari ' . $matches[1];
            $icon = 'globe';
        }

        $result = array('title' => $title, 'icon' => $icon);
        self::$cache['b:' . $ua] = $result;
        return $result;
    }

    public function returnOS()
    {
        $ua = $this->ua;
        if (isset(self::$cache['o:' . $ua])) {
            return self::$cache['o:' . $ua];
        }

        $title = __('未知操作系统', 'fluentpress');
        $icon = 'globe';

        if (preg_match('/win/i', $ua)) {
            $icon = 'grid';
            if (preg_match('/Windows NT 6.1/i', $ua)) {
                $title = 'Windows 7';
            } elseif (preg_match('/Windows 98/i', $ua)) {
                $title = 'Windows 98';
            } elseif (preg_match('/Windows NT 5.0/i', $ua)) {
                $title = 'Windows 2000';
            } elseif (preg_match('/Windows NT 5.1/i', $ua)) {
                $title = 'Windows XP';
            } elseif (preg_match('/Windows NT 5.2/i', $ua)) {
                $title = preg_match('/Win64/i', $ua) ? 'Windows XP 64 bit' : 'Windows Server 2003';
            } elseif (preg_match('/Windows NT 6.0/i', $ua)) {
                $title = 'Windows Vista';
            } elseif (preg_match('/Windows NT 6.2/i', $ua)) {
                $title = 'Windows 8';
            } elseif (preg_match('/Windows NT 6.3/i', $ua)) {
                $title = 'Windows 8.1';
            } elseif (preg_match('/Windows NT 10.0/i', $ua)) {
                // UA 冻结后 Windows 11 仍上报 NT 10.0，沿用原主题文案
                $title = 'Windows 10';
            } elseif (preg_match('/Windows Phone/i', $ua)) {
                $parts = explode(';', $ua);
                $title = isset($parts[2]) ? trim($parts[2]) : 'Windows Phone';
                $icon = 'phone';
            } else {
                $title = 'Windows';
            }
        } elseif (preg_match('#iPod.*.CPU.([a-zA-Z0-9.( _)]+)#i', $ua)) {
            $title = 'iPod ';
            $icon = 'phone';
        } elseif (preg_match('/iPhone OS ([_0-9]+)/i', $ua)) {
            $title = 'iPhone ';
            $icon = 'phone';
        } elseif (preg_match('/iPad; CPU OS ([_0-9]+)/i', $ua)) {
            $title = 'iPad ';
            $icon = 'phone';
        } elseif (preg_match('/Mac OS X ([0-9_]+)/i', $ua)) {
            $title = 'Mac OSX';
            $icon = 'grid';
        } elseif (preg_match('/Macintosh/i', $ua)) {
            $title = 'Mac OS';
            $icon = 'grid';
        } elseif (preg_match('/CrOS/i', $ua)) {
            $title = 'Google Chrome OS';
            $icon = 'globe';
        } elseif (preg_match('/Linux/i', $ua)) {
            $title = 'Linux';
            $icon = 'code';
            if (preg_match('/Ubuntu/i', $ua)) {
                $title = 'Ubuntu Linux';
            } elseif (preg_match('#Debian#i', $ua)) {
                $title = 'Debian GNU/Linux';
            } elseif (preg_match('#Fedora#i', $ua)) {
                $title = 'Fedora Linux';
            } elseif (preg_match('/Android.([0-9. _]+)/i', $ua)) {
                $title = 'Android';
                $icon = 'phone';
            }
        } elseif (preg_match('/Android.([0-9. _]+)/i', $ua)) {
            $title = 'Android';
            $icon = 'phone';
        }

        $result = array('title' => $title, 'icon' => $icon);
        self::$cache['o:' . $ua] = $result;
        return $result;
    }
}