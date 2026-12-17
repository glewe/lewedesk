const m=e=>{let t=String(e??"").trim();return t.startsWith("//")?t=`https:${t}`:/^https?:\/\//i.test(t)||(t=`https://${t}`),t.endsWith("/")?t:`${t}/`},c=(e,t=()=>{})=>{const o=document.getElementById("matomo-script"),s=e?.matomo_analytics==="true",r=String(e?.matomo_url??"").trim(),i=String(e?.matomo_siteid??"").trim();if(s&&r&&i){if(o)return;const a=document.createElement("script");a.id="matomo-script",a.type="text/javascript";const n=m(r);a.text=`
        var _paq = window._paq = window._paq || [];
        _paq.push(['trackPageView']);
        _paq.push(['enableLinkTracking']);
        (function() {
          var u=${JSON.stringify(n)};
          _paq.push(['setTrackerUrl', u+'matomo.php']);
          _paq.push(['setSiteId', ${JSON.stringify(i)}]);
          var d=document, g=d.createElement('script'), s=d.getElementsByTagName('script')[0];
          g.type='text/javascript'; g.async=true; g.src=u+'matomo.js'; s.parentNode.insertBefore(g,s);
        })();
      `,document.head.appendChild(a),t("[Main] Matomo script injected")}else o&&(o.remove(),t("[Main] Matomo script removed"))};export{c as a};
