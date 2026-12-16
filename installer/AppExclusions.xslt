<xsl:stylesheet version="1.0"
    xmlns:xsl="http://www.w3.org/1999/XSL/Transform"
    xmlns:wix="http://schemas.microsoft.com/wix/2006/wi">
  <xsl:output method="xml" indent="yes"/>

  <!-- Identity transform: copy everything through unchanged -->
  <xsl:template match="@*|node()">
    <xsl:copy>
      <xsl:apply-templates select="@*|node()"/>
    </xsl:copy>
  </xsl:template>

  <!-- Exclude PDB debug symbols -->
  <xsl:template match="wix:File[contains(@Source, '.pdb')]"/>

  <!-- Exclude satellite resource DLLs -->
  <xsl:template match="wix:File[contains(@Source, '.resources.dll')]"/>
</xsl:stylesheet>
