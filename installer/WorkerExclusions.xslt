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

  <!-- Exclude worker executable (manually authored in WorkerFiles ComponentGroup) -->
  <xsl:template match="wix:File[contains(@Source, 'FolderSync.Worker.exe')]"/>

  <!-- Exclude appsettings.json (manually authored with NeverOverwrite=yes) -->
  <xsl:template match="wix:File[contains(@Source, 'appsettings.json') and not(contains(@Source, 'appsettings.Development.json'))]"/>

  <!-- Exclude appsettings.Development.json (manually authored with NeverOverwrite=yes) -->
  <xsl:template match="wix:File[contains(@Source, 'appsettings.Development.json')]"/>
</xsl:stylesheet>
