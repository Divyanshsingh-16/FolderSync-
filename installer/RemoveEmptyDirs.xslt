<xsl:stylesheet version="1.0"
    xmlns:xsl="http://www.w3.org/1999/XSL/Transform"
    xmlns:wix="http://wixtoolset.org/schemas/v4/wxs">
  <xsl:output method="xml" indent="yes"/>

  <!-- Identity transform: copy everything through unchanged -->
  <xsl:template match="@*|node()">
    <xsl:copy>
      <xsl:apply-templates select="@*|node()"/>
    </xsl:copy>
  </xsl:template>

  <!-- Remove Components that have no File children (empty directory components) -->
  <xsl:template match="wix:Component[not(wix:File)]"/>

  <!-- Remove ComponentRef elements that reference removed Components -->
  <xsl:template match="wix:ComponentRef[@Id = //wix:Component[not(wix:File)]/@Id]"/>

  <!-- Remove Directory elements that have no Component or Directory children after processing -->
  <xsl:template match="wix:Directory[not(wix:Component) and not(wix:Directory)]"/>
</xsl:stylesheet>