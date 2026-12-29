<?xml version="1.0" encoding="UTF-8"?>
<xsl:stylesheet version="1.0" xmlns:xsl="http://www.w3.org/1999/XSL/Transform" xmlns:s="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1" exclude-result-prefixes="s image">
<xsl:output method="html" encoding="UTF-8" indent="yes"/>
<xsl:template match="/">
<html dir="{{dir}}">
<head>
<meta name="viewport" content="width=device-width, initial-scale=1"/>
<meta name="robots" content="noindex, follow"/>
<title>{{title}}</title>
<style>
body{margin:0;background:#f6f7f9;color:#111827;font:14px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",Tahoma,sans-serif}
.wrap{max-width:1100px;margin:0 auto;padding:40px 20px}
h1{margin:0 0 6px;font-size:26px}
p{margin:0 0 16px;color:#6b7280}
.card{background:#fff;border:1px solid #e5e7eb;border-radius:12px;overflow:hidden}
table{width:100%;border-collapse:collapse}
th{background:#fafafa;color:#6b7280;font-size:12px;font-weight:600;text-transform:uppercase;text-align:start;padding:10px 16px;border-bottom:1px solid #e5e7eb}
td{padding:10px 16px;border-bottom:1px solid #f1f2f4;direction:ltr;text-align:start}
tr:last-child td{border-bottom:0}
a{color:#e8590c;text-decoration:none;word-break:break-all}
a:hover{text-decoration:underline}
.count{display:inline-block;margin-inline-start:6px;padding:1px 8px;border-radius:99px;background:#fff1e8;color:#e8590c;font-weight:600}
.num{white-space:nowrap;color:#6b7280}
</style>
</head>
<body>
<div class="wrap">
<h1>{{title}}</h1>
<p>{{intro}}</p>
<xsl:choose>
<xsl:when test="s:sitemapindex">
<p>{{index_n}} <span class="count"><xsl:value-of select="count(s:sitemapindex/s:sitemap)"/></span></p>
<div class="card"><table>
<tr><th>{{col_file}}</th><th>{{col_date}}</th></tr>
<xsl:for-each select="s:sitemapindex/s:sitemap">
<tr><td><a href="{s:loc}"><xsl:value-of select="s:loc"/></a></td><td class="num"><xsl:value-of select="concat(substring(s:lastmod,1,10),' ',substring(s:lastmod,12,5))"/></td></tr>
</xsl:for-each>
</table></div>
</xsl:when>
<xsl:otherwise>
<p><a href="{{index_url}}">&#8592; {{back}}</a></p>
<p>{{urls_n}} <span class="count"><xsl:value-of select="count(s:urlset/s:url)"/></span></p>
<div class="card"><table>
<tr><th>{{col_url}}</th><th>{{col_img}}</th><th>{{col_date}}</th></tr>
<xsl:for-each select="s:urlset/s:url">
<tr><td><a href="{s:loc}"><xsl:value-of select="s:loc"/></a></td><td class="num"><xsl:value-of select="count(image:image)"/></td><td class="num"><xsl:value-of select="concat(substring(s:lastmod,1,10),' ',substring(s:lastmod,12,5))"/></td></tr>
</xsl:for-each>
</table></div>
</xsl:otherwise>
</xsl:choose>
</div>
</body>
</html>
</xsl:template>
</xsl:stylesheet>
