using System.Globalization;
using System.Windows.Data;

namespace FolderSync.App.Converters;

public sealed class InverseBooleanConverter : IValueConverter
{
    public object Convert(object value, Type targetType, object parameter, CultureInfo culture)
        => value is not bool boolean || !boolean;

    public object ConvertBack(object value, Type targetType, object parameter, CultureInfo culture)
        => value is not bool boolean || !boolean;
}
